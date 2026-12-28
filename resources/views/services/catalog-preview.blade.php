@extends('layouts.campo')

@section('title', 'Prévia')
@section('page-title', 'Prévia do prestador')
@section('user-role', 'Catálogo de serviços')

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

    $labels = \App\Support\ServiceConfigurationLabels::class;

    $providerFields = $version
        ->fields
        ->filter(
            fn ($field) =>
                (bool) $field->visible_to_provider
                && (bool) $field->editable_by_provider
        );

    $phaseMeta = [
        'order' => [
            'label' => 'Dados do serviço',
            'short' => 'Finalizar',
            'icon' => 'ph-clipboard-text',
            'description' => 'Informações solicitadas ao criar a ordem.',
        ],

        'start' => [
            'label' => 'Iniciar serviço',
            'short' => 'Iniciar',
            'icon' => 'ph-play-circle',
            'description' => 'Dados solicitados no início da execução.',
        ],

        'execution' => [
            'label' => 'Durante a execução',
            'short' => 'Executar',
            'icon' => 'ph-wrench',
            'description' => 'Informações preenchidas enquanto o serviço acontece.',
        ],

        'finish' => [
            'label' => 'Finalizar serviço',
            'short' => 'Finalizar',
            'icon' => 'ph-flag-checkered',
            'description' => 'Dados e evidências solicitados antes do envio.',
        ],

        'review' => [
            'label' => 'Conferência',
            'short' => 'Conferência',
            'icon' => 'ph-magnifying-glass',
            'description' => 'Campos disponíveis durante a etapa de conferência.',
        ],
    ];

    $phaseFields = collect();

    foreach (array_keys($phaseMeta) as $phase) {
        $phaseFields->put(
            $phase,
            $providerFields
                ->where('phase', $phase)
                ->values()
        );
    }

    $evidenceTypes = [
        'image',
        'file',
        'signature',
    ];

    $createOrderAllowed =
        (bool) $version->allow_provider_create_order;

    $membersOnly =
        (bool) $version->members_only;

    $reviewLabel =
        $version->review_mode === 'automatic'
            ? 'Aprovação automática'
            : 'Conferência pela gestão';

    $statusLabel = match ($version->status) {
        'draft' => 'Rascunho',
        'published' => 'Publicada',
        'retired' => 'Substituída',
        default => \Illuminate\Support\Str::headline(
            (string) $version->status
        ),
    };
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="provider-preview">
    <header class="pv-head">
        <div class="pv-head-main">
            <span
                class="pv-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-eye"></i>
            </span>

            <div class="pv-head-copy">
                <small>Prévia do prestador</small>

                <h1>{{ $version->service->name }}</h1>

                <p>
                    Versão {{ $version->version }}
                    · {{ $statusLabel }}
                    · {{ $reviewLabel }}
                </p>
            </div>
        </div>

        <a
            class="pv-back"
            href="{{ route(
                'services.catalog.show',
                [
                    $tenantSlug,
                    $version,
                ]
            ) }}"
        >
            <i class="ph-duotone ph-arrow-left"></i>
            <span>Voltar à configuração</span>
        </a>
    </header>

    <nav
        class="pv-mode"
        aria-label="Contexto da prévia"
    >
        <button
            class="pv-mode-button active"
            type="button"
            data-preview-mode="create"
        >
            <i class="ph-duotone ph-plus-circle"></i>

            <span class="pv-mode-copy">
                <strong>Criação da ordem</strong>
                <small>Como o prestador registra uma nova ordem</small>
            </span>
        </button>

        <button
            class="pv-mode-button"
            type="button"
            data-preview-mode="execution"
        >
            <i class="ph-duotone ph-play-circle"></i>

            <span class="pv-mode-copy">
                <strong>Execução do serviço</strong>
                <small>Como os campos aparecem durante o trabalho</small>
            </span>
        </button>
    </nav>

    <section class="pv-app">
        <header class="pv-app-top">
            <div class="pv-app-title">
                <span
                    class="pv-app-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-briefcase"></i>
                </span>

                <span class="pv-app-title-copy">
                    <small>Área do prestador</small>

                    <strong>
                        {{ $version->service->name }}
                    </strong>
                </span>
            </div>

            <span class="pv-preview-badge">
                <i class="ph-duotone ph-eye"></i>
                Somente prévia
            </span>
        </header>

        {{-- ==================================================
             CRIAÇÃO
             ================================================== --}}

        <div
            class="pv-screen"
            data-preview-screen="create"
        >
            @if(!$createOrderAllowed)
                <div class="pv-readonly-note">
                    <i class="ph-duotone ph-info"></i>

                    <span>
                        A criação de ordens pelo prestador está desativada
                        para este serviço. A sequência abaixo mostra apenas
                        como a configuração ficaria caso essa permissão
                        fosse habilitada.
                    </span>
                </div>
            @endif

            <nav
                class="pv-create-steps"
                aria-label="Etapas da criação da ordem"
            >
                @foreach([
                    ['Serviço', 'Escolha'],
                    ['Pessoa', 'Beneficiário'],
                    ['Agendamento', 'Data e local'],
                    ['Finalizar', 'Dados do serviço'],
                ] as $index => $step)
                    <button
                        class="
                            pv-create-step
                            {{ $index === 0 ? 'active' : '' }}
                        "
                        type="button"
                        data-create-step="{{ $index }}"
                    >
                        <strong>
                            {{ $index + 1 }}. {{ $step[0] }}
                        </strong>

                        <small>{{ $step[1] }}</small>
                    </button>
                @endforeach
            </nav>

            <div class="pv-create-body">
                <div
                    class="pv-create-pane"
                    data-create-pane="0"
                >
                    <div class="pv-section-title">
                        <span class="pv-section-title-icon">
                            <i class="ph-duotone ph-wrench"></i>
                        </span>

                        <span class="pv-section-title-copy">
                            <strong>Serviço</strong>

                            <span>
                                O serviço já aparece selecionado nesta prévia.
                            </span>
                        </span>
                    </div>

                    <div class="pv-choice">
                        <span class="pv-choice-icon">
                            <i class="ph-duotone ph-wrench"></i>
                        </span>

                        <span class="pv-choice-copy">
                            <small>Serviço selecionado</small>

                            <strong>
                                {{ $version->service->name }}
                                · v{{ $version->version }}
                            </strong>
                        </span>

                        <i class="ph-duotone ph-check-circle"></i>
                    </div>

                    <div class="pv-readonly-note">
                        <i class="ph-duotone ph-info"></i>

                        <span>
                            Unidade principal:
                            <strong>{{ $version->unit }}</strong>.
                            Nesta tela de catálogo não há outros serviços
                            para selecionar.
                        </span>
                    </div>
                </div>

                <div
                    class="pv-create-pane"
                    data-create-pane="1"
                    hidden
                >
                    <div class="pv-section-title">
                        <span class="pv-section-title-icon">
                            <i class="ph-duotone ph-user-circle"></i>
                        </span>

                        <span class="pv-section-title-copy">
                            <strong>Pessoa</strong>

                            <span>
                                Identificação do beneficiário da ordem.
                            </span>
                        </span>
                    </div>

                    <div class="pv-grid">
                        <div class="pv-field">
                            <span class="pv-label">
                                Associado
                                @if($membersOnly)
                                    <span class="pv-required">*</span>
                                @endif
                            </span>

                            <div class="pv-choice">
                                <span class="pv-choice-icon">
                                    <i class="ph-duotone ph-user"></i>
                                </span>

                                <span class="pv-choice-copy">
                                    <small>
                                        {{
                                            $membersOnly
                                                ? 'Obrigatório neste serviço'
                                                : 'Opcional'
                                        }}
                                    </small>

                                    <strong>
                                        Selecionar associado
                                    </strong>
                                </span>

                                <i class="ph-duotone ph-caret-right"></i>
                            </div>
                        </div>

                        <label class="pv-field">
                            <span class="pv-label">
                                Nome do beneficiário
                            </span>

                            <input
                                class="pv-control"
                                disabled
                                placeholder="Nome da pessoa atendida"
                            >
                        </label>
                    </div>
                </div>

                <div
                    class="pv-create-pane"
                    data-create-pane="2"
                    hidden
                >
                    <div class="pv-section-title">
                        <span class="pv-section-title-icon">
                            <i class="ph-duotone ph-calendar-check"></i>
                        </span>

                        <span class="pv-section-title-copy">
                            <strong>Agendamento</strong>

                            <span>
                                Data, horário e local planejados.
                            </span>
                        </span>
                    </div>

                    <div class="pv-grid">
                        <label class="pv-field">
                            <span class="pv-label">
                                Data
                                <span class="pv-required">*</span>
                            </span>

                            <input
                                class="pv-control"
                                type="date"
                                disabled
                            >
                        </label>

                        <label class="pv-field">
                            <span class="pv-label">
                                Horário
                                <span class="pv-required">*</span>
                            </span>

                            <input
                                class="pv-control"
                                type="time"
                                disabled
                            >
                        </label>

                        <label class="pv-field full">
                            <span class="pv-label">
                                Local
                            </span>

                            <input
                                class="pv-control"
                                disabled
                                placeholder="Local de execução"
                            >
                        </label>
                    </div>
                </div>

                <div
                    class="pv-create-pane"
                    data-create-pane="3"
                    hidden
                >
                    <div class="pv-section-title">
                        <span class="pv-section-title-icon">
                            <i class="ph-duotone ph-clipboard-text"></i>
                        </span>

                        <span class="pv-section-title-copy">
                            <strong>Dados do serviço</strong>

                            <span>
                                Campos definidos para o momento da criação.
                            </span>
                        </span>
                    </div>

                    @php
                        $orderFields =
                            $phaseFields->get('order');

                        $orderDataFields =
                            $orderFields->reject(
                                fn ($field) =>
                                    in_array(
                                        $field->type,
                                        $evidenceTypes,
                                        true
                                    )
                            );

                        $orderEvidenceFields =
                            $orderFields->filter(
                                fn ($field) =>
                                    in_array(
                                        $field->type,
                                        $evidenceTypes,
                                        true
                                    )
                            );
                    @endphp

                    @if($orderFields->isEmpty())
                        <div class="pv-empty">
                            Nenhum campo adicional será solicitado
                            durante a criação desta ordem.
                        </div>
                    @else
                        <div class="pv-grid">
                            @foreach($orderDataFields as $field)
                                <label
                                    class="
                                        pv-field
                                        {{
                                            $field->type === 'textarea'
                                                ? 'full'
                                                : ''
                                        }}
                                    "
                                >
                                    <span class="pv-label">
                                        {{ $field->label }}

                                        @if($field->required)
                                            <span class="pv-required">*</span>
                                        @endif

                                        @if($field->unit)
                                            <span class="pv-unit">
                                                ({{ $field->unit }})
                                            </span>
                                        @endif
                                    </span>

                                    @if($field->type === 'textarea')
                                        <textarea
                                            class="pv-control"
                                            disabled
                                            placeholder="{{ $field->placeholder }}"
                                        ></textarea>
                                    @elseif($field->type === 'boolean')
                                        <select
                                            class="pv-control"
                                            disabled
                                        >
                                            <option>Selecione</option>
                                            <option>Sim</option>
                                            <option>Não</option>
                                        </select>
                                    @elseif(
                                        in_array(
                                            $field->type,
                                            [
                                                'select',
                                                'member',
                                                'associate',
                                                'provider',
                                                'asset',
                                            ],
                                            true
                                        )
                                    )
                                        <select
                                            class="pv-control"
                                            disabled
                                        >
                                            <option>Selecione</option>

                                            @foreach(
                                                (array) ($field->options ?? [])
                                                as $key => $option
                                            )
                                                <option>
                                                    {{ $option }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input
                                            class="pv-control"
                                            type="{{
                                                in_array(
                                                    $field->type,
                                                    [
                                                        'integer',
                                                        'decimal',
                                                        'money',
                                                        'quantity',
                                                        'meter',
                                                    ],
                                                    true
                                                )
                                                    ? 'number'
                                                    : (
                                                        $field->type === 'date'
                                                            ? 'date'
                                                            : (
                                                                $field->type === 'datetime'
                                                                    ? 'datetime-local'
                                                                    : 'text'
                                                            )
                                                    )
                                            }}"
                                            disabled
                                            placeholder="{{ $field->placeholder }}"
                                        >
                                    @endif

                                    @if($field->help)
                                        <small class="pv-help">
                                            {{ $field->help }}
                                        </small>
                                    @endif
                                </label>
                            @endforeach

                            @foreach($orderEvidenceFields as $field)
                                <div class="pv-field full">
                                    <span class="pv-label">
                                        {{ $field->label }}

                                        @if($field->required)
                                            <span class="pv-required">*</span>
                                        @endif
                                    </span>

                                    <div class="pv-evidence">
                                        <i
                                            class="
                                                ph-duotone
                                                {{
                                                    $field->type === 'image'
                                                        ? 'ph-camera'
                                                        : (
                                                            $field->type === 'signature'
                                                                ? 'ph-signature'
                                                                : 'ph-file-arrow-up'
                                                        )
                                                }}
                                            "
                                        ></i>

                                        <strong>
                                            {{
                                                $field->type === 'image'
                                                    ? 'Adicionar foto'
                                                    : (
                                                        $field->type === 'signature'
                                                            ? 'Registrar assinatura'
                                                            : 'Adicionar arquivo'
                                                    )
                                            }}
                                        </strong>

                                        <small>
                                            Este controle ficará disponível
                                            ao prestador durante o preenchimento.
                                        </small>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <footer class="pv-create-actions">
                <button
                    class="pv-button"
                    type="button"
                    data-create-previous
                    disabled
                >
                    <i class="ph-duotone ph-arrow-left"></i>
                    Voltar
                </button>

                <button
                    class="pv-button primary"
                    type="button"
                    data-create-next
                >
                    Continuar
                    <i class="ph-duotone ph-arrow-right"></i>
                </button>
            </footer>
        </div>

        {{-- ==================================================
             EXECUÇÃO
             ================================================== --}}

        <div
            class="pv-screen"
            data-preview-screen="execution"
            hidden
        >
            <div class="pv-order-facts">
                <div class="pv-order-fact">
                    <small>Beneficiário</small>
                    <strong>Pessoa vinculada à ordem</strong>
                </div>

                <div class="pv-order-fact">
                    <small>Prestador</small>
                    <strong>Prestador responsável</strong>
                </div>

                <div class="pv-order-fact">
                    <small>Agendamento</small>
                    <strong>Data e horário da ordem</strong>
                </div>

                <div class="pv-order-fact">
                    <small>Local</small>
                    <strong>Local informado</strong>
                </div>
            </div>

            <nav
                class="pv-workflow"
                aria-label="Fluxo da execução"
            >
                @foreach([
                    'start',
                    'execution',
                    'finish',
                    'review',
                ] as $index => $phase)
                    <button
                        class="
                            pv-workflow-step
                            {{ $index === 0 ? 'active' : '' }}
                        "
                        type="button"
                        data-execution-phase="{{ $phase }}"
                    >
                        <span class="pv-workflow-icon">
                            <i
                                class="
                                    ph-duotone
                                    {{ $phaseMeta[$phase]['icon'] }}
                                "
                            ></i>
                        </span>

                        <span class="pv-workflow-copy">
                            <strong>
                                {{ $phaseMeta[$phase]['short'] }}
                            </strong>

                            <small>
                                {{ $phaseMeta[$phase]['description'] }}
                            </small>
                        </span>
                    </button>
                @endforeach
            </nav>

            <div class="pv-execution-body">
                @foreach([
                    'start',
                    'execution',
                    'finish',
                    'review',
                ] as $phase)
                    @php
                        $fields =
                            $phaseFields->get($phase);

                        $dataFields =
                            $fields->reject(
                                fn ($field) =>
                                    in_array(
                                        $field->type,
                                        $evidenceTypes,
                                        true
                                    )
                            );

                        $evidenceFields =
                            $fields->filter(
                                fn ($field) =>
                                    in_array(
                                        $field->type,
                                        $evidenceTypes,
                                        true
                                    )
                            );
                    @endphp

                    <div
                        class="pv-phase-pane"
                        data-phase-pane="{{ $phase }}"
                        @if($phase !== 'start') hidden @endif
                    >
                        <div class="pv-section-title">
                            <span class="pv-section-title-icon">
                                <i
                                    class="
                                        ph-duotone
                                        {{ $phaseMeta[$phase]['icon'] }}
                                    "
                                ></i>
                            </span>

                            <span class="pv-section-title-copy">
                                <strong>
                                    {{ $phaseMeta[$phase]['label'] }}
                                </strong>

                                <span>
                                    {{ $phaseMeta[$phase]['description'] }}
                                </span>
                            </span>
                        </div>

                        @if($fields->isEmpty())
                            <div class="pv-empty">
                                Nenhum campo será solicitado ao prestador
                                nesta fase.
                            </div>
                        @else
                            <div class="pv-grid">
                                @foreach($dataFields as $field)
                                    <label
                                        class="
                                            pv-field
                                            {{
                                                $field->type === 'textarea'
                                                    ? 'full'
                                                    : ''
                                            }}
                                        "
                                    >
                                        <span class="pv-label">
                                            {{ $field->label }}

                                            @if($field->required)
                                                <span class="pv-required">*</span>
                                            @endif

                                            @if($field->unit)
                                                <span class="pv-unit">
                                                    ({{ $field->unit }})
                                                </span>
                                            @endif
                                        </span>

                                        @if($field->type === 'textarea')
                                            <textarea
                                                class="pv-control"
                                                disabled
                                                placeholder="{{ $field->placeholder }}"
                                            ></textarea>
                                        @elseif($field->type === 'boolean')
                                            <select
                                                class="pv-control"
                                                disabled
                                            >
                                                @unless($field->required)
                                                    <option>Não informado</option>
                                                @endunless

                                                <option>Não</option>
                                                <option>Sim</option>
                                            </select>
                                        @elseif(
                                            in_array(
                                                $field->type,
                                                [
                                                    'select',
                                                    'member',
                                                    'associate',
                                                    'provider',
                                                    'asset',
                                                ],
                                                true
                                            )
                                        )
                                            <select
                                                class="pv-control"
                                                disabled
                                            >
                                                <option>Selecione</option>

                                                @foreach(
                                                    (array) ($field->options ?? [])
                                                    as $key => $option
                                                )
                                                    <option>
                                                        {{ $option }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input
                                                class="pv-control"
                                                type="{{
                                                    in_array(
                                                        $field->type,
                                                        [
                                                            'integer',
                                                            'decimal',
                                                            'money',
                                                            'quantity',
                                                            'meter',
                                                        ],
                                                        true
                                                    )
                                                        ? 'number'
                                                        : (
                                                            $field->type === 'date'
                                                                ? 'date'
                                                                : (
                                                                    $field->type === 'datetime'
                                                                        ? 'datetime-local'
                                                                        : 'text'
                                                                )
                                                        )
                                                }}"
                                                disabled
                                                placeholder="{{ $field->placeholder }}"
                                            >
                                        @endif

                                        @if($field->help)
                                            <small class="pv-help">
                                                {{ $field->help }}
                                            </small>
                                        @endif
                                    </label>
                                @endforeach

                                @foreach($evidenceFields as $field)
                                    <div class="pv-field full">
                                        <span class="pv-label">
                                            {{ $field->label }}

                                            @if($field->required)
                                                <span class="pv-required">*</span>
                                            @endif
                                        </span>

                                        <div class="pv-evidence">
                                            <i
                                                class="
                                                    ph-duotone
                                                    {{
                                                        $field->type === 'image'
                                                            ? 'ph-camera'
                                                            : (
                                                                $field->type === 'signature'
                                                                    ? 'ph-signature'
                                                                    : 'ph-file-arrow-up'
                                                            )
                                                    }}
                                                "
                                            ></i>

                                            <strong>
                                                {{
                                                    $field->type === 'image'
                                                        ? 'Adicionar foto'
                                                        : (
                                                            $field->type === 'signature'
                                                                ? 'Registrar assinatura'
                                                                : 'Adicionar arquivo'
                                                        )
                                                }}
                                            </strong>

                                            <small>
                                                {{
                                                    $field->help
                                                        ?: 'Controle de evidência exibido ao prestador.'
                                                }}
                                            </small>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if($phase === 'start')
                            <div class="pv-readonly-note">
                                <i class="ph-duotone ph-info"></i>

                                <span>
                                    Ao confirmar esta etapa, a ordem entra
                                    em execução e os campos seguintes ficam
                                    disponíveis.
                                </span>
                            </div>
                        @elseif($phase === 'finish')
                            <div class="pv-readonly-note">
                                <i class="ph-duotone ph-paper-plane-tilt"></i>

                                <span>
                                    Após preencher os dados obrigatórios,
                                    o prestador envia a execução para
                                    {{
                                        $version->review_mode === 'automatic'
                                            ? 'conclusão automática'
                                            : 'conferência da gestão'
                                    }}.
                                </span>
                            </div>
                        @elseif($phase === 'review')
                            <div class="pv-readonly-note">
                                <i class="ph-duotone ph-magnifying-glass"></i>

                                <span>
                                    Nesta etapa o prestador acompanha a
                                    situação da execução e eventuais solicitações
                                    de correção.
                                </span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>
</main>

<script>
document.addEventListener(
    'DOMContentLoaded',
    () => {
        const modeButtons = [
            ...document.querySelectorAll(
                '[data-preview-mode]'
            ),
        ];

        const screens = [
            ...document.querySelectorAll(
                '[data-preview-screen]'
            ),
        ];

        const showMode = mode => {
            modeButtons.forEach(button => {
                button.classList.toggle(
                    'active',
                    button.dataset.previewMode
                        === mode
                );
            });

            screens.forEach(screen => {
                screen.hidden =
                    screen.dataset.previewScreen
                    !== mode;
            });
        };

        modeButtons.forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    showMode(
                        button.dataset.previewMode
                    );
                }
            );
        });

        const createButtons = [
            ...document.querySelectorAll(
                '[data-create-step]'
            ),
        ];

        const createPanes = [
            ...document.querySelectorAll(
                '[data-create-pane]'
            ),
        ];

        const previous =
            document.querySelector(
                '[data-create-previous]'
            );

        const next =
            document.querySelector(
                '[data-create-next]'
            );

        let createStep = 0;

        const showCreateStep = index => {
            createStep =
                Math.max(
                    0,
                    Math.min(
                        index,
                        createPanes.length - 1
                    )
                );

            createButtons.forEach(
                (
                    button,
                    buttonIndex
                ) => {
                    button.classList.toggle(
                        'active',
                        buttonIndex
                            === createStep
                    );

                    if (
                        buttonIndex
                            === createStep
                    ) {
                        button.scrollIntoView({
                            behavior: 'smooth',
                            inline: 'center',
                            block: 'nearest',
                        });
                    }
                }
            );

            createPanes.forEach(
                (
                    pane,
                    paneIndex
                ) => {
                    pane.hidden =
                        paneIndex
                            !== createStep;
                }
            );

            if (previous) {
                previous.disabled =
                    createStep === 0;
            }

            if (next) {
                const last =
                    createStep
                    === createPanes.length - 1;

                next.innerHTML =
                    last
                        ? '<i class="ph-duotone ph-eye"></i> Prévia concluída'
                        : 'Continuar <i class="ph-duotone ph-arrow-right"></i>';

                next.disabled = last;
            }
        };

        createButtons.forEach(
            (
                button,
                index
            ) => {
                button.addEventListener(
                    'click',
                    () => {
                        showCreateStep(index);
                    }
                );
            }
        );

        previous?.addEventListener(
            'click',
            () => {
                showCreateStep(
                    createStep - 1
                );
            }
        );

        next?.addEventListener(
            'click',
            () => {
                showCreateStep(
                    createStep + 1
                );
            }
        );

        const workflowButtons = [
            ...document.querySelectorAll(
                '[data-execution-phase]'
            ),
        ];

        const phasePanes = [
            ...document.querySelectorAll(
                '[data-phase-pane]'
            ),
        ];

        const showPhase = phase => {
            workflowButtons.forEach(
                button => {
                    const active =
                        button.dataset
                            .executionPhase
                        === phase;

                    button.classList.toggle(
                        'active',
                        active
                    );

                    if (active) {
                        button.scrollIntoView({
                            behavior: 'smooth',
                            inline: 'center',
                            block: 'nearest',
                        });
                    }
                }
            );

            phasePanes.forEach(pane => {
                pane.hidden =
                    pane.dataset.phasePane
                    !== phase;
            });
        };

        workflowButtons.forEach(
            button => {
                button.addEventListener(
                    'click',
                    () => {
                        showPhase(
                            button.dataset
                                .executionPhase
                        );
                    }
                );
            }
        );

        showMode('create');
        showCreateStep(0);
        showPhase('start');
    }
);
</script>
</div>
@endsection