@extends('layouts.campo')

@section('title', $order->number)
@section('page-title', $order->service->name)
@section('page-subtitle', 'Acompanhe a execução, evidências, conferência e valores desta ordem.')
@section('user-role', ($operator ?? false) ? 'Operação de serviços' : 'Prestador')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'provider',
        'orders',
        $tenantSlug
    );

    $execution = $order->execution;

    /*
     * Mantidos porque também ficam disponíveis para o partial
     * provider._service-fields.
     */
    $fields = collect(
        data_get(
            $execution->catalog_snapshot,
            'fields',
            []
        )
    );

    $evidenceFields = $fields->whereIn(
        'type',
        ['image', 'file', 'signature']
    );

    $uploadedKeys = $execution->evidences
        ->pluck('field_key');

    $providerOverride = $order
        ->serviceVersion
        ?->providerRates
        ?->first(
            fn ($rate) =>
                $rate->active
                && (int) $rate->service_provider_id
                    === (int) $order->service_provider_id
        );

    $snapshottedCompensation = data_get(
        $execution->catalog_snapshot,
        'provider_compensation'
    );

    $providerPricingMethod = is_array($snapshottedCompensation)
        ? data_get($snapshottedCompensation, 'method')
        : data_get($execution->catalog_snapshot, 'provider_pricing_method', $order->serviceVersion?->provider_pricing_method);

    $providerConfiguredRate = is_array($snapshottedCompensation)
        ? data_get($snapshottedCompensation, $providerPricingMethod === 'percent_of_base' ? 'percentage' : 'rate')
        : ($providerPricingMethod === 'fixed'
            ? ($providerOverride?->fixed_amount ?? $providerOverride?->rate ?? $order->serviceVersion?->default_provider_rate)
            : ($providerPricingMethod === 'percent_of_base'
                ? ($providerOverride?->percentage ?? $order->serviceVersion?->provider_percentage)
                : ($providerOverride?->rate ?? $providerOverride?->fixed_amount ?? $order->serviceVersion?->default_provider_rate)));

    $providerPricingSource = is_array($snapshottedCompensation)
        ? data_get($snapshottedCompensation, 'source')
        : ($providerOverride ? 'provider_override' : 'service_version_default');

    $statusLabels = [
        'draft' => 'Aguardando início',
        'rejected' => 'Correção solicitada',
        'in_progress' => 'Em execução',
        'submitted' => 'Enviado para conferência',
        'validated' => 'Concluído',
    ];

    $statusMeta = [
        'draft' => [
            'class' => 'is-draft',
            'icon' => 'ph-clock-countdown',
        ],
        'rejected' => [
            'class' => 'is-rejected',
            'icon' => 'ph-warning-circle',
        ],
        'in_progress' => [
            'class' => 'is-progress',
            'icon' => 'ph-play-circle',
        ],
        'submitted' => [
            'class' => 'is-submitted',
            'icon' => 'ph-paper-plane-tilt',
        ],
        'validated' => [
            'class' => 'is-validated',
            'icon' => 'ph-seal-check',
        ],
    ];

    $executionStatus =
        $execution->status
        ?? 'draft';

    $executionStatusLabel =
        $statusLabels[$executionStatus]
        ?? \Illuminate\Support\Str::headline(
            (string) $executionStatus
        );

    $executionStatusMeta =
        $statusMeta[$executionStatus]
        ?? [
            'class' => 'is-neutral',
            'icon' => 'ph-circle',
        ];

    $stepIndex = match ($executionStatus) {
        'draft', 'rejected' => 0,
        'in_progress' => 1,
        'submitted' => 2,
        'validated' => 3,
        default => 0,
    };

    $workflowSteps = [
        [
            'label' => 'Iniciar',
            'icon' => 'ph-play',
        ],
        [
            'label' => 'Executar',
            'icon' => 'ph-wrench',
        ],
        [
            'label' => 'Conferência',
            'icon' => 'ph-magnifying-glass',
        ],
        [
            'label' => 'Concluído',
            'icon' => 'ph-flag',
        ],
    ];

    $beneficiaryName =
        $order->beneficiary_snapshot['name']
        ?? 'Sem beneficiário';

    $providerName =
        $order->provider_snapshot['name']
        ?? $order->serviceProvider?->name
        ?? '—';

    $locationLabel =
        $order->location
        ?: 'Local não informado';

    $scheduledLabel =
        $order->scheduled_at
            ?->format('d/m/Y H:i')
        ?? 'Não agendado';

    $customerPricingMethod =
        $order->serviceVersion?->customer_pricing_method;

    $formatMethod = static function ($method): string {
        return match ($method) {
            'fixed' => 'Valor fixo por execução',
            'quantity_x_rate' => 'Quantidade × tarifa',
            'percent_of_base' => 'Percentual da cobrança',
            default => '—',
        };
    };

    $formatMoney = static fn ($value): string =>
        'R$ ' . number_format(
            (float) ($value ?? 0),
            2,
            ',',
            '.'
        );

    $receivablePreview =
        $financialPreview
            ? (float) (
                $financialPreview['receivable_total']
                ?? 0
            )
            : null;

    $payablePreview =
        $financialPreview
            ? (float) (
                $financialPreview['payable_total']
                ?? 0
            )
            : null;

    $quantityPreview = $financialPreview['primary_quantity'] ?? null;
    $isHourly = static fn ($unit): bool => in_array(mb_strtolower(trim((string) $unit)), ['h', 'hora', 'horas'], true);
    $formatReading = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    $quantityUnit = $isHourly($execution->unit) ? 'h' : trim((string) $execution->unit);

    $evidenceTotal =
        $execution->evidences->count();

    $evidenceConfiguredTotal =
        $evidenceFields->count();

    $canApprove =
        $executionStatus === 'submitted'
        && ($operator ?? false)
        && auth()
            ->user()
            ->checkPermissionTo(
                'approve_service_execution'
            );

    /*
     * Valores escalares usados pela interface.
     * O JavaScript os lê pelos atributos data-* do <main>.
     */
    $draftUrl = route(
        $managementExecution ?? false ? 'services.management.execute.draft' : 'provider.orders.draft',
        [
            $tenantSlug,
            $order,
        ]
    );

    $serviceLocalKey = implode(
        ':',
        [
            'service-order-draft',
            (string) $tenantSlug,
            (string) $order->id,
        ]
    );

    $savedValues = collect(
        $execution->values ?? []
    )->filter(
        static fn ($value) =>
            $value !== null
            && $value !== ''
    );
    $savedPauses = collect();
    foreach ($savedValues as $key => $value) {
        if (!str_starts_with((string) $key, 'meter_pauses_')) {
            continue;
        }
        $savedValues->forget($key);
        $meterKey = substr($key, strlen('meter_pauses_'));
        $meterField = $fields->firstWhere('key', $meterKey);
        if ($meterField && !(($operator ?? false) ? ($meterField['visible_to_management'] ?? true) : ($meterField['visible_to_provider'] ?? false))) {
            continue;
        }

        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $pauses = collect(is_array($decoded) ? $decoded : [])->filter(
            fn ($pause) => is_array($pause) && (is_numeric($pause['stop'] ?? null) || is_numeric($pause['resume'] ?? null))
        )->values();
        if ($pauses->isNotEmpty()) {
            $unit = $meterField['unit'] ?? $execution->unit;
            $savedPauses->push([
                'label' => $meterField['label'] ?? 'Leituras',
                'unit' => $isHourly($unit) ? 'h' : $unit,
                'pauses' => $pauses,
            ]);
        }
    }
@endphp

@section('content')
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css"
>



<main
    class="service-execution ui-scope"
    data-draft-url="{{ $draftUrl }}"
    data-local-key="{{ $serviceLocalKey }}"
    data-execution-status="{{ $executionStatus }}"
>
    @if($errors->any())
        <div class="svc-alert danger" role="alert" tabindex="-1" id="form-errors">
            <span class="svc-alert-icon" aria-hidden="true"><i class="ph-fill ph-warning-circle"></i></span>
            <div><strong>Não foi possível concluir a ordem.</strong><ul class="svc-alert-list">@foreach($errors->all() as $message)<li>{{$message}}</li>@endforeach</ul><small>Os dados preenchidos permanecem na tela. Corrija somente os itens indicados e envie novamente.</small></div>
        </div>
    @endif
    {{-- =========================================================
         CABEÇALHO + FLUXO
         ========================================================= --}}
    <section class="svc-panel svc-top">
        <header
            class="
                svc-header
                {{ $executionStatusMeta['class'] }}
            "
        >
            <div class="svc-header-main">
                <a
                    class="svc-back"
                    href="{{ route(($managementExecution ?? false) ? 'services.management.show' : 'provider.orders', ($managementExecution ?? false) ? [$tenantSlug, $order] : ['tenant' => $tenantSlug]) }}"
                    aria-label="Voltar às ordens"
                    title="Voltar às ordens"
                >
                    <i class="ph-fill ph-arrow-left"></i>
                </a>

                <span
                    class="svc-header-icon"
                    aria-hidden="true"
                >
                    <i
                        class="
                            ph-fill
                            {{ $executionStatusMeta['icon'] }}
                        "
                    ></i>
                </span>

                <div class="svc-header-copy">
                    <div class="svc-hero-kicker">
                        <span class="svc-kicker-rule" aria-hidden="true"></span>
                        ORDEM DE SERVIÇO
                        <span class="svc-hero-number">{{ $order->number }}</span>
                    </div>
                    <h1>{{ $order->service->name }}</h1>
                    @if($execution && (!($operator ?? false) || $provider || auth()->user()->checkPermissionTo('manage_service_resources')))
                        <a href="#recursos-da-ordem">Recursos da ordem</a>
                    @endif
                    @if(($provider || ($operator ?? false)) && !($managementExecution ?? false))
                        <a href="{{ route('provider.orders.beneficiary-copy', [$tenantSlug, $order]) }}" target="_blank" rel="noopener" data-sgc-pdf>OS · Via do beneficiário</a>
                        <a href="{{ url('/provider-offline.html').'?'.http_build_query(['tenant' => $tenantSlug, 'os' => $order->id]) }}">Abrir no modo offline</a>
                    @endif
                    <div class="svc-meta">
                        <span>
                            <i class="ph ph-user-circle" aria-hidden="true"></i>
                            <span class="svc-meta-text">{{ $beneficiaryName }}</span>
                        </span>
                        <span>
                            <i class="ph ph-map-pin" aria-hidden="true"></i>
                            <span class="svc-meta-text">{{ $locationLabel }}</span>
                        </span>
                    </div>
                </div>
            </div>

            <div class="svc-header-side">
                <span class="svc-status-caption">SITUAÇÃO ATUAL</span>
                <span class="svc-status">
                    <i class="ph-fill {{ $executionStatusMeta['icon'] }}" aria-hidden="true"></i>
                    {{ $executionStatusLabel }}
                </span>
                <span class="svc-hero-stage">Etapa {{ $stepIndex + 1 }} de 4</span>
                @if(in_array($executionStatus, ['draft', 'rejected', 'in_progress'], true))
                    <a class="svc-hero-jump" href="#svc-work-area">
                        Continuar operação
                        <i class="ph ph-arrow-down-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        </header>

        <div class="svc-workflow">
            <nav
                class="svc-steps"
                aria-label="Etapas da execução"
            >
                @foreach($workflowSteps as $index => $step)
                    @php
                        $stepDone =
                            $index < $stepIndex;

                        $stepCurrent =
                            $index === $stepIndex;

                        $stepRejected =
                            $executionStatus === 'rejected'
                            && $stepCurrent;
                    @endphp

                    <div
                        class="
                            svc-step
                            {{ $stepDone ? 'done' : '' }}
                            {{ $stepCurrent ? 'current' : '' }}
                            {{ $stepRejected ? 'rejected' : '' }}
                            {{
                                $executionStatus === 'validated'
                                && $index === 3
                                    ? 'validated-step'
                                    : ''
                            }}
                        "
                        data-step="{{ $index + 1 }}"
                        @if($stepCurrent)
                            aria-current="step"
                        @endif
                    >
                        <span
                            class="svc-step-icon"
                            aria-hidden="true"
                        >
                            <i
                                class="
                                    ph-fill
                                    {{
                                        $executionStatus === 'validated'
                                        && $index === 3
                                            ? 'ph-check-circle'
                                            : $step['icon']
                                    }}
                                "
                            ></i>
                        </span>

                        <span class="svc-step-copy">
                            <span class="svc-step-counter">ETAPA 0{{ $index + 1 }}</span>
                            <strong>
                                {{ $executionStatus === 'rejected' && $index === 0
                                    ? 'Corrigir'
                                    : $step['label'] }}
                            </strong>
                        </span>
                    </div>
                @endforeach
            </nav>
        </div>
    </section>

    {{-- Área operacional: ação primeiro, ficha da ordem em segundo plano. --}}
    <div class="svc-workbench" id="svc-work-area">
        <div class="svc-primary-lane">
            <div class="svc-task-heading {{ $executionStatusMeta['class'] }}">
                <div class="svc-task-heading-copy">
                    <span class="svc-task-label"><span aria-hidden="true">●</span> ETAPA ATUAL</span>
                    <h2>{{ match($executionStatus) {
                        'draft' => 'Tudo pronto para começar',
                        'rejected' => 'Uma correção precisa de você',
                        'in_progress' => 'Registre o trabalho realizado',
                        'submitted' => 'Serviço enviado para conferência',
                        'validated' => 'Execução concluída',
                        default => 'Acompanhe esta ordem',
                    } }}</h2>
                    <p>{{ match($executionStatus) {
                        'draft' => 'Preencha as informações iniciais para colocar esta ordem em execução.',
                        'rejected' => 'Confira a observação da revisão e reenvie os dados corrigidos.',
                        'in_progress' => 'Complete os dados da operação, anexe evidências e envie para conferência.',
                        'submitted' => 'Os dados foram enviados. A conclusão depende da conferência autorizada.',
                        'validated' => 'Consulte os dados registrados e as evidências desta operação.',
                        default => 'Consulte os dados desta ordem.',
                    } }}</p>
                </div>
                <span class="svc-task-heading-icon" aria-hidden="true"><i class="ph-fill {{ $executionStatusMeta['icon'] }}"></i></span>
            </div>

    {{-- =========================================================
         INÍCIO / CORREÇÃO
         ========================================================= --}}
    @if(
        in_array(
            $executionStatus,
            ['draft', 'rejected'],
            true
        )
    )
        <section class="svc-panel svc-action-panel">
            <header
                class="svc-panel-head"
                style="
                    --panel-tone:
                        {{ $executionStatus === 'rejected'
                            ? 'var(--svc-red)'
                            : 'var(--svc-blue)' }};
                    --panel-soft:
                        {{ $executionStatus === 'rejected'
                            ? 'var(--svc-red-soft)'
                            : 'var(--svc-blue-soft)' }};
                "
            >
                <div class="svc-panel-title">
                    <span
                        class="svc-panel-icon"
                        aria-hidden="true"
                    >
                        <i
                            class="
                                ph-fill
                                {{ $executionStatus === 'rejected'
                                    ? 'ph-arrow-counter-clockwise'
                                    : 'ph-play-circle' }}
                            "
                        ></i>
                    </span>

                    <div class="svc-panel-copy">
                        <h2>
                            {{ $executionStatus === 'rejected'
                                ? 'Corrigir e reiniciar'
                                : 'Iniciar serviço' }}
                        </h2>

                    </div>
                </div>
            </header>

            <div class="svc-form-body">
                @if($execution->review_reason)
                    <div class="svc-alert danger">
                        <span
                            class="svc-alert-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-fill ph-warning-circle"></i>
                        </span>

                        <div>
                            <strong>
                                Correção solicitada:
                            </strong>

                            {{ $execution->review_reason }}
                        </div>
                    </div>
                @endif

                <form
                    data-async-service-form
                    method="post"
                    enctype="multipart/form-data"
                    action="{{ route(
                        ($managementExecution ?? false) ? 'services.management.execute.start' : 'provider.orders.start',
                        [
                            $tenantSlug,
                            $order,
                        ]
                    ) }}"
                    class="svc-form"
                >
                    @csrf

                    <input
                        type="hidden"
                        name="operation_key"
                        value="{{ \Illuminate\Support\Str::uuid() }}"
                    >

                    @include(
                        'provider._service-fields',
                        [
                            'execution' => $execution,
                            'phase' => 'start',
                            'operator' => $operator ?? false,
                            'tenantSlug' => $tenantSlug,
                        ]
                    )

                    <div class="svc-form-actions">
                        <button
                            type="submit"
                            class="svc-btn primary"
                        >
                            <i class="ph-fill ph-play-circle"></i>

                            {{ $executionStatus === 'rejected'
                                ? 'Salvar correções e reiniciar'
                                : 'Salvar dados e iniciar' }}
                        </button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    {{-- =========================================================
         EXECUÇÃO
         ========================================================= --}}
    @if($executionStatus === 'in_progress')
        <section class="svc-panel svc-action-panel">
            <header
                class="svc-panel-head"
                style="
                    --panel-tone:var(--svc-cyan);
                    --panel-soft:var(--svc-cyan-soft);
                "
            >
                <div class="svc-panel-title">
                    <span
                        class="svc-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-wrench"></i>
                    </span>

                    <div class="svc-panel-copy">
                        <h2>Registrar execução</h2>

                    </div>
                </div>
            </header>

            <div class="svc-form-body">
                <form
                    id="execution-form"
                    data-async-service-form
                    data-preview-url="{{ route(($managementExecution ?? false) ? 'services.management.execute.preview' : 'provider.orders.preview', [$tenantSlug, $order]) }}"
                    method="post"
                    enctype="multipart/form-data"
                    action="{{ route(
                        ($managementExecution ?? false) ? 'services.management.execute.submit' : 'provider.orders.submit',
                        [
                            $tenantSlug,
                            $order,
                        ]
                    ) }}"
                    class="svc-form"
                >
                    @csrf

                    <input
                        type="hidden"
                        name="operation_key"
                        value="{{ \Illuminate\Support\Str::uuid() }}"
                    >

                    @include('provider._service-fields', [
                        'execution' => $execution,
                        'phase' => 'start',
                        'operator' => $operator ?? false,
                        'tenantSlug' => $tenantSlug,
                        'sectionTitle' => 'Dados do início',
                    ])

                    @include('provider._service-fields', [
                        'execution' => $execution,
                        'phase' => 'execution',
                        'operator' => $operator ?? false,
                        'tenantSlug' => $tenantSlug,
                        'sectionTitle' => 'Dados da execução',
                    ])

                    @include('provider._service-fields', [
                        'execution' => $execution,
                        'phase' => 'finish',
                        'operator' => $operator ?? false,
                        'tenantSlug' => $tenantSlug,
                        'sectionTitle' => 'Dados do término',
                    ])

                    <section class="svc-live-totals" data-service-totals aria-labelledby="svc-live-totals-title">
                        <h3 id="svc-live-totals-title"><strong>Resumo da execução</strong></h3>
                        <dl>
                            <div>
                                <dt>{{ $isHourly($execution->unit) ? 'Horas trabalhadas' : 'Quantidade calculada' }}</dt>
                                <dd data-total="quantity" data-unit="{{ $quantityUnit }}">{{ $quantityPreview === null ? 'A calcular' : trim($formatReading($quantityPreview).' '.$quantityUnit) }}</dd>
                            </div>
                            <div><dt>Organização recebe</dt><dd data-total="receivable">{{ $receivablePreview === null ? 'A calcular' : $formatMoney($receivablePreview) }}</dd></div>
                            <div><dt>Prestador recebe</dt><dd data-total="payable">{{ $payablePreview === null ? 'A calcular' : $formatMoney($payablePreview) }}</dd></div>
                        </dl>
                        <p role="status" data-total-status>{{ $financialPreview ? 'Estimativa com os dados registrados.' : 'Preencha as medições para calcular.' }}</p>
                    </section>

                    <div class="svc-form-actions">
                        <button
                            type="button"
                            class="svc-btn"
                            data-save-draft
                        >
                            <i class="ph-fill ph-floppy-disk"></i>
                            Salvar rascunho
                        </button>

                        <button
                            type="submit"
                            class="svc-btn primary"
                        >
                            <i class="ph-fill ph-paper-plane-tilt"></i>
                            Finalizar e enviar
                        </button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    @if($savedValues->isNotEmpty() || $savedPauses->isNotEmpty())
        <section class="svc-panel svc-recorded-panel">
            <header
                class="svc-panel-head"
                style="
                    --panel-tone:var(--svc-blue);
                    --panel-soft:var(--svc-blue-soft);
                "
            >
                <div class="svc-panel-title">
                    <span
                        class="svc-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-clock-counter-clockwise"></i>
                    </span>

                    <div class="svc-panel-copy">
                        <h2>Dados já registrados</h2>
                        <p>Valores salvos anteriormente nesta execução.</p>
                    </div>
                </div>
            </header>

            <table
                class="svc-info-table"
                aria-label="Dados já registrados"
            >
                <tbody>
                    @foreach($savedValues as $key => $value)
                        @php
                            $savedField = $fields->firstWhere(
                                'key',
                                $key
                            );

                            $savedLabel =
                                $savedField['label']
                                ?? \Illuminate\Support\Str::headline(
                                    (string) $key
                                );

                            $savedUnit = data_get(
                                $savedField,
                                'unit'
                            );

                            $savedDisplayValue = is_bool($value)
                                ? ($value ? 'Sim' : 'Não')
                                : (
                                    is_array($value)
                                        ? implode(', ', $value)
                                        : $value
                                );
                        @endphp

                        <tr>
                            <th>{{ $savedLabel }}</th>

                            <td>
                                {{ $savedDisplayValue }}

                                @if($savedUnit)
                                    {{ $savedUnit }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @foreach($savedPauses as $group)
                        <tr>
                            <th scope="row">{{ $savedPauses->count() > 1 ? 'Pausas · '.$group['label'] : 'Pausas do horímetro' }}</th>
                            <td>
                                <ul class="svc-saved-pauses">
                                    @foreach($group['pauses'] as $pause)
                                        <li>
                                            @if(is_numeric($pause['stop'] ?? null))
                                                <span>Pausa <strong>{{ $formatReading($pause['stop']) }} {{ $group['unit'] }}</strong></span>
                                            @endif
                                            @if(is_numeric($pause['resume'] ?? null))
                                                <span>Retorno <strong>{{ $formatReading($pause['resume']) }} {{ $group['unit'] }}</strong></span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif


    {{-- =========================================================
         EVIDÊNCIAS JÁ ENVIADAS
         ========================================================= --}}
    @if($execution->evidences->isNotEmpty())
        <section class="svc-panel svc-files-panel">
            <header
                class="svc-panel-head"
                style="
                    --panel-tone:var(--svc-violet);
                    --panel-soft:var(--svc-violet-soft);
                "
            >
                <div class="svc-panel-title">
                    <span class="svc-panel-icon" aria-hidden="true">
                        <i class="ph-fill ph-files"></i>
                    </span>

                    <div class="svc-panel-copy">
                        <h2>Arquivos enviados</h2>
                        <p>Evidências vinculadas a esta execução.</p>
                    </div>
                </div>

                <span class="svc-count">
                    <i class="ph-fill ph-paperclip"></i>
                    {{ $evidenceTotal }}
                </span>
            </header>

            <div class="svc-evidence-wrap">
                <table class="svc-evidence-table" aria-label="Arquivos enviados">
                    <thead>
                        <tr>
                            <th>Arquivo</th>
                            <th>Vinculado a</th>
                            <th>Prévia</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($execution->evidences as $evidence)
                            @php
                                $evidenceMime = (string) (
                                    $evidence->document->mime_type
                                    ?? ''
                                );

                                $evidenceUrl = route(
                                    'provider.evidences.download',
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
                                        strtolower(
                                            (string) $evidence
                                                ->document
                                                ->name
                                        ),
                                        '.pdf'
                                    );

                                $evidenceField = $fields->firstWhere(
                                    'key',
                                    $evidence->field_key
                                );

                                $evidenceFieldType = data_get(
                                    $evidenceField,
                                    'type'
                                );

                                $evidenceFieldLabel =
                                    data_get(
                                        $evidenceField,
                                        'label'
                                    )
                                    ?? (
                                        $evidence->field_key
                                            ? \Illuminate\Support\Str::headline(
                                                (string) $evidence->field_key
                                            )
                                            : 'Arquivo da execução'
                                    );

                                /*
                                 * Campo de dado ao qual esta evidência pertence.
                                 * Primeiro usa evidence_for_field do catálogo.
                                 * Se não existir, tenta a mesma inferência
                                 * inicial/final usada no partial de campos.
                                 */
                                $representedFieldKey = data_get(
                                    $evidenceField,
                                    'evidence_for_field'
                                );

                                if (!$representedFieldKey && $evidenceField) {
                                    $normalizedEvidenceLabel = str(
                                        (string) $evidenceFieldLabel
                                    )
                                        ->ascii()
                                        ->lower()
                                        ->toString();

                                    $evidenceKeyword = collect(
                                        [
                                            'inicial',
                                            'inicio',
                                            'final',
                                            'fim',
                                        ]
                                    )->first(
                                        static fn (string $word): bool =>
                                            str_contains(
                                                $normalizedEvidenceLabel,
                                                $word
                                            )
                                    );

                                    if ($evidenceKeyword) {
                                        $representedField = $fields->first(
                                            static function ($candidate) use ($evidenceKeyword): bool {
                                                $candidateType = data_get(
                                                    $candidate,
                                                    'type'
                                                );

                                                if (
                                                    in_array(
                                                        $candidateType,
                                                        [
                                                            'image',
                                                            'file',
                                                            'signature',
                                                        ],
                                                        true
                                                    )
                                                ) {
                                                    return false;
                                                }

                                                $candidateLabel = str(
                                                    (string) data_get(
                                                        $candidate,
                                                        'label',
                                                        ''
                                                    )
                                                )
                                                    ->ascii()
                                                    ->lower()
                                                    ->toString();

                                                return str_contains(
                                                    $candidateLabel,
                                                    $evidenceKeyword
                                                );
                                            }
                                        );

                                        $representedFieldKey = data_get(
                                            $representedField,
                                            'key'
                                        );
                                    }
                                }

                                $representedField = $representedFieldKey
                                    ? $fields->firstWhere(
                                        'key',
                                        $representedFieldKey
                                    )
                                    : null;

                                $representedLabel = $representedField
                                    ? (
                                        data_get(
                                            $representedField,
                                            'label'
                                        )
                                        ?? \Illuminate\Support\Str::headline(
                                            (string) $representedFieldKey
                                        )
                                    )
                                    : $evidenceFieldLabel;

                                $representedUnit = data_get(
                                    $representedField,
                                    'unit'
                                );

                                $representedValue = $representedFieldKey
                                    ? data_get(
                                        $execution->values,
                                        $representedFieldKey
                                    )
                                    : null;

                                if (is_bool($representedValue)) {
                                    $representedDisplayValue = $representedValue
                                        ? 'Sim'
                                        : 'Não';
                                } elseif (is_array($representedValue)) {
                                    $representedDisplayValue = implode(
                                        ', ',
                                        $representedValue
                                    );
                                } else {
                                    $representedDisplayValue =
                                        $representedValue;
                                }

                                if ($evidenceFieldType === 'signature') {
                                    $evidenceIcon = 'ph-signature';
                                    $evidenceKind = 'signature';
                                    $previewType = $evidenceIsImage
                                        ? 'image'
                                        : 'file';
                                } elseif ($evidenceIsImage) {
                                    $evidenceIcon = 'ph-image-square';
                                    $evidenceKind = 'image';
                                    $previewType = 'image';
                                } elseif ($evidenceIsPdf) {
                                    $evidenceIcon = 'ph-file-pdf';
                                    $evidenceKind = 'pdf';
                                    $previewType = 'pdf';
                                } else {
                                    $evidenceIcon = 'ph-file';
                                    $evidenceKind = 'file';
                                    $previewType = 'file';
                                }
                            @endphp

                            <tr class="svc-evidence-row">
                                <td data-label="Arquivo">
                                    <div class="evidence-name">
                                        <span
                                            class="evidence-icon {{ $evidenceKind }}"
                                            aria-hidden="true"
                                        >
                                            <i class="ph-fill {{ $evidenceIcon }}"></i>
                                        </span>

                                        <span class="evidence-copy">
                                            <strong>
                                                {{ $evidence->document->name }}
                                            </strong>

                                            <small>
                                                {{ $evidenceIsImage
                                                    ? 'Imagem'
                                                    : (
                                                        $evidenceIsPdf
                                                            ? 'Documento PDF'
                                                            : (
                                                                $evidenceFieldType === 'signature'
                                                                    ? 'Assinatura'
                                                                    : 'Arquivo'
                                                            )
                                                    ) }}
                                            </small>
                                        </span>
                                    </div>
                                </td>

                                <td data-label="Vinculado a">
                                    <div class="svc-evidence-link">
                                        <span class="svc-evidence-link-icon">
                                            <i class="ph-fill ph-link-simple"></i>
                                        </span>

                                        <span class="svc-evidence-link-copy">
                                            <strong>
                                                {{ $representedLabel }}
                                            </strong>

                                            @if(
                                                $representedDisplayValue !== null
                                                && $representedDisplayValue !== ''
                                            )
                                                <small>
                                                    {{ $representedDisplayValue }}
                                                    @if($representedUnit)
                                                        {{ $representedUnit }}
                                                    @endif
                                                </small>
                                            @else
                                                <small>
                                                    {{ $representedFieldKey
                                                        ? 'Valor não informado'
                                                        : 'Evidência independente' }}
                                                </small>
                                            @endif
                                        </span>
                                    </div>
                                </td>

                                <td data-label="Prévia">
                                    <div class="svc-evidence-preview-cell">
                                        @if($evidenceIsImage)
                                            <button
                                                type="button"
                                                class="
                                                    svc-evidence-thumb
                                                    svc-preview-trigger
                                                "
                                                data-preview-url="{{ $evidenceUrl }}"
                                                data-preview-type="image"
                                                data-preview-title="{{ $evidence->document->name }}"
                                                aria-label="Ampliar {{ $evidence->document->name }}"
                                            >
                                                <img
                                                    src="{{ $evidenceUrl }}"
                                                    alt=""
                                                    loading="lazy"
                                                >

                                                <span aria-hidden="true">
                                                    <i class="ph-fill ph-arrows-out"></i>
                                                </span>
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                class="
                                                    svc-file-preview-button
                                                    {{ $evidenceKind }}
                                                    svc-preview-trigger
                                                "
                                                data-preview-url="{{ $evidenceUrl }}"
                                                data-preview-type="{{ $previewType }}"
                                                data-preview-title="{{ $evidence->document->name }}"
                                            >
                                                <i
                                                    class="
                                                        ph-fill
                                                        {{ $evidenceIcon }}
                                                    "
                                                ></i>
                                            </button>
                                        @endif

                                        @unless($evidenceIsImage)
                                            <button
                                                type="button"
                                                class="
                                                    svc-table-link
                                                    svc-preview-trigger
                                                "
                                                data-preview-url="{{ $evidenceUrl }}"
                                                data-preview-type="{{ $previewType }}"
                                                data-preview-title="{{ $evidence->document->name }}"
                                            >
                                                <i class="ph-fill ph-eye"></i>
                                                Visualizar
                                            </button>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- =========================================================
         CONFERÊNCIA / CONCLUSÃO
         ========================================================= --}}
    @if(
        in_array(
            $executionStatus,
            ['submitted', 'validated'],
            true
        )
    )
        <section class="svc-panel svc-review-panel">
            <header
                class="svc-panel-head"
                style="
                    --panel-tone:
                        {{ $executionStatus === 'validated'
                            ? 'var(--svc-green)'
                            : 'var(--svc-amber)' }};
                    --panel-soft:
                        {{ $executionStatus === 'validated'
                            ? 'var(--svc-green-soft)'
                            : 'var(--svc-amber-soft)' }};
                "
            >
                <div class="svc-panel-title">
                    <span
                        class="svc-panel-icon"
                        aria-hidden="true"
                    >
                        <i
                            class="
                                ph-fill
                                {{ $executionStatus === 'validated'
                                    ? 'ph-seal-check'
                                    : 'ph-magnifying-glass' }}
                            "
                        ></i>
                    </span>

                    <div class="svc-panel-copy">
                        <h2>
                            {{ $executionStatus === 'validated'
                                ? 'Execução concluída'
                                : 'Aguardando conferência' }}
                        </h2>

                        <p>
                            Dados e cálculos registrados
                            para conferência.
                        </p>
                    </div>
                </div>
            </header>

            <div class="svc-review-body">
                <div class="svc-review-layout">
                    @include('services._execution-review')

                    @if($canApprove)
                        <div class="svc-review-action">
                            <form
                                data-async-service-form
                                method="post"
                                action="{{ route(
                                    ($managementExecution ?? false) ? 'services.management.execute.approve' : 'provider.orders.approve',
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
                                    type="submit"
                                    class="svc-btn primary"
                                >
                                    <i class="ph-fill ph-seal-check"></i>
                                    Conferir e concluir ordem
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

        </div> {{-- /svc-primary-lane --}}
        <aside class="svc-context-lane" aria-label="Ficha da ordem">
            <div class="svc-aside-overline"><span aria-hidden="true"></span> FICHA DA ORDEM</div>
            <h2 class="svc-aside-heading">Informações essenciais</h2>
    {{-- =========================================================
         CONTEXTO RÁPIDO DA ORDEM
         ========================================================= --}}
    <section class="svc-quick-context">
        <div class="svc-quick-facts">
            <div class="svc-quick-fact schedule">
                <span class="svc-quick-icon" aria-hidden="true">
                    <i class="ph-fill ph-calendar-check"></i>
                </span>
                <span class="svc-quick-copy">
                    <small>Agendamento</small>
                    <strong>{{ $scheduledLabel }}</strong>
                </span>
            </div>

            <div class="svc-quick-fact provider">
                <span class="svc-quick-icon" aria-hidden="true">
                    <i class="ph-fill ph-user-gear"></i>
                </span>
                <span class="svc-quick-copy">
                    <small>Prestador</small>
                    <strong>{{ $providerName }}</strong>
                </span>
            </div>

            <div class="svc-quick-fact evidence">
                <span class="svc-quick-icon" aria-hidden="true">
                    <i class="ph-fill ph-images-square"></i>
                </span>
                <span class="svc-quick-copy">
                    <small>Evidências</small>
                    <strong>
                        {{ $evidenceTotal }}
                        @if($evidenceConfiguredTotal > 0)
                            de {{ $evidenceConfiguredTotal }}
                        @else
                            enviada(s)
                        @endif
                    </strong>
                </span>
            </div>
        </div>

        <details class="svc-order-details">
            <summary>
                <span>
                    <i class="ph-fill ph-info"></i>
                    Detalhes da ordem
                </span>

                <i
                    class="ph-fill ph-caret-down svc-details-caret"
                    aria-hidden="true"
                ></i>
            </summary>

            <div class="svc-order-details-body">
                <dl class="svc-details-list">
                    <div class="svc-detail-item order">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-receipt"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Ordem</dt>
                            <dd>{{ $order->number }}</dd>
                        </span>
                    </div>

                    <div class="svc-detail-item service">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-wrench"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Serviço</dt>
                            <dd>{{ $order->service->name }}</dd>
                        </span>
                    </div>

                    <div class="svc-detail-item beneficiary">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-user-circle"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Beneficiário</dt>
                            <dd>{{ $beneficiaryName }}</dd>
                        </span>
                    </div>

                    <div class="svc-detail-item provider">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-user-gear"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Prestador</dt>
                            <dd>{{ $providerName }}</dd>
                        </span>
                    </div>

                    <div class="svc-detail-item schedule">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-calendar-check"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Agendamento</dt>
                            <dd>{{ $scheduledLabel }}</dd>
                        </span>
                    </div>

                    <div class="svc-detail-item location">
                        <span class="svc-detail-icon" aria-hidden="true">
                            <i class="ph-fill ph-map-pin"></i>
                        </span>

                        <span class="svc-detail-copy">
                            <dt>Local</dt>
                            <dd>{{ $locationLabel }}</dd>
                        </span>
                    </div>
                </dl>
            </div>
        </details>
    </section>

    @if($executionStatus !== 'in_progress')
    <section class="svc-finance-strip">
        <div class="svc-finance-item receivable">
            <span>
                <i class="ph-fill ph-bank"></i>
                Organização recebe
            </span>

            <strong>
                {{ $receivablePreview !== null
                    ? $formatMoney($receivablePreview)
                    : 'A calcular' }}
            </strong>

            <small>
                {{ $formatMethod($customerPricingMethod) }}
                @if($order->serviceVersion?->customer_rate)
                    · {{ $formatMoney($order->serviceVersion->customer_rate) }}
                @endif
            </small>
        </div>

        <div class="svc-finance-divider" aria-hidden="true"></div>

        <div class="svc-finance-item payable">
            <span>
                <i class="ph-fill ph-hand-coins"></i>
                Prestador recebe
            </span>

            <strong>
                {{ $payablePreview !== null
                    ? $formatMoney($payablePreview)
                    : 'A calcular' }}
            </strong>

            <small>
                {{ $formatMethod($providerPricingMethod) }}
                @if($providerConfiguredRate)
                    · {{ $formatMoney($providerConfiguredRate) }}
                @endif
            </small>
        </div>
    </section>
    @endif

        </aside>
    </div> {{-- /svc-workbench --}}

    <dialog
        class="svc-file-viewer"
        id="svc-file-viewer"
        aria-label="Visualização do arquivo"
    >
        <div class="svc-file-viewer-toolbar">
            <span class="svc-file-viewer-title" id="svc-file-viewer-title">
                Visualização
            </span>

            <button
                type="button"
                class="svc-file-viewer-close"
                data-file-viewer-close
                aria-label="Fechar visualização"
                title="Fechar"
            >
                <i class="ph-fill ph-x-circle"></i>
            </button>
        </div>

        <div class="svc-file-viewer-stage">
            <img
                id="svc-file-viewer-image"
                class="svc-file-viewer-image"
                src=""
                alt="Imagem ampliada"
                hidden
            >

            <iframe
                id="svc-file-viewer-frame"
                class="svc-file-viewer-frame"
                src="about:blank"
                title="Prévia do documento"
                hidden
            ></iframe>

            <div
                id="svc-file-viewer-fallback"
                class="svc-file-viewer-fallback"
                hidden
            >
                <span class="svc-file-viewer-fallback-icon">
                    <i class="ph-fill ph-file"></i>
                </span>

                <strong>Este arquivo não possui prévia incorporada.</strong>

                <a
                    id="svc-file-viewer-open"
                    class="svc-btn"
                    href="#"
                    target="_blank"
                    rel="noopener"
                >
                    <i class="ph-fill ph-arrow-square-out"></i>
                    Abrir arquivo
                </a>
            </div>
        </div>
    </dialog>


    @if($execution && (!($operator ?? false) || $provider || auth()->user()->checkPermissionTo('manage_service_resources')))
        @include('services._resource-wizard', ['resourceManagement' => ($operator ?? false) && auth()->user()->checkPermissionTo('manage_service_resources')])
    @endif

    <div
        class="svc-reload-overlay"
        id="svc-reload-overlay"
        hidden
        role="status"
        aria-live="assertive"
        aria-busy="true"
    >
        <div class="svc-reload-card">
            <span class="svc-reload-spinner" aria-hidden="true">
                <i class="ph-fill ph-spinner-gap"></i>
            </span>

            <strong id="svc-reload-title">
                Atualizando ordem…
            </strong>

            <small id="svc-reload-copy">
                Salvando o novo estado e recarregando a tela.
            </small>
        </div>
    </div>

</main>

<script>
    const serviceWorkspace =
        document.querySelector('.service-execution');

    const serviceDraftUrl =
        serviceWorkspace?.dataset.draftUrl || '';

    const serviceLocalKey =
        serviceWorkspace?.dataset.localKey || '';

    const serviceExecutionStatus =
        serviceWorkspace?.dataset.executionStatus || '';

    const previewForm = document.getElementById('execution-form');
    const totals = previewForm?.querySelector('[data-service-totals]');

    if (totals) {
        const status = totals.querySelector('[data-total-status]');
        const fields = [...totals.querySelectorAll('[data-total]')];
        const money = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
        const quantity = new Intl.NumberFormat('pt-BR', {maximumFractionDigits: 4});
        const showTotals = (result = {}) => {
            fields.forEach(field => {
                const value = result[field.dataset.total];
                if (value == null) {
                    field.textContent = 'A calcular';
                } else if (field.dataset.total === 'quantity') {
                    field.textContent = [quantity.format(value), field.dataset.unit].filter(Boolean).join(' ');
                } else {
                    field.textContent = money.format(value);
                }
            });
        };
        let timer;
        let pending;
        let requestedData;
        let retryAt = 0;

        const updatePreview = (force = false) => {
            const data = new URLSearchParams();
            for (const [key, value] of new FormData(previewForm)) {
                if (key === '_token' || (key.startsWith('values[') && typeof value === 'string')) data.append(key, value);
            }
            const payload = data.toString();
            if (!force && requestedData === payload) return;
            requestedData = payload;
            clearTimeout(timer);
            pending?.abort();
            const request = pending = new AbortController();
            const waiting = 'Aguarde um pouco para atualizar a estimativa. Você pode continuar preenchendo.';
            status.textContent = retryAt > Date.now() ? waiting : 'Atualizando a estimativa…';
            timer = setTimeout(async () => {
                status.textContent = 'Atualizando a estimativa…';
                try {
                    const response = await fetch(previewForm.dataset.previewUrl, {
                        method: 'POST', body: data, signal: request.signal, globalLoader: false,
                        headers: {'Accept': 'application/json'},
                    });
                    if (request.signal.aborted) return;
                    if (response.status === 429) {
                        const retryAfter = response.headers.get('Retry-After');
                        retryAt = /^\d+$/.test(retryAfter) ? Date.now() + Number(retryAfter) * 1000 : Date.parse(retryAfter);
                        if (!(retryAt > Date.now())) retryAt = Date.now() + 60_000;
                        requestedData = undefined;
                        showTotals();
                        status.textContent = waiting;
                        return;
                    }
                    if (response.status === 422) {
                        showTotals();
                        status.textContent = 'Confira os dados do serviço para calcular a estimativa.';
                        return;
                    }
                    if (!response.ok) throw new Error('Preview unavailable');
                    const result = await response.json();
                    if (request.signal.aborted) return;
                    showTotals(result);
                    status.textContent = 'Estimativa com os dados desta tela.';
                } catch {
                    if (!request.signal.aborted) {
                        requestedData = undefined;
                        showTotals();
                        status.textContent = 'Prévia indisponível. Altere um campo para tentar novamente.';
                    }
                }
            }, Math.max(450, retryAt - Date.now()));
        };

        ['input', 'change'].forEach(event => previewForm.addEventListener(event, ({target}) => {
            if (target.name?.startsWith('values[')) updatePreview();
        }));
        window.addEventListener('pageshow', event => { if (event.persisted) updatePreview(true); });
        window.addEventListener('load', () => updatePreview(), {once: true});
    }

    const serviceReloadOverlay =
        document.getElementById('svc-reload-overlay');

    const serviceReloadTitle =
        document.getElementById('svc-reload-title');

    const serviceReloadCopy =
        document.getElementById('svc-reload-copy');

    const serviceFileViewer =
        document.getElementById('svc-file-viewer');

    const serviceFileViewerImage =
        document.getElementById('svc-file-viewer-image');

    const serviceFileViewerFrame =
        document.getElementById('svc-file-viewer-frame');

    const serviceFileViewerFallback =
        document.getElementById('svc-file-viewer-fallback');

    const serviceFileViewerOpen =
        document.getElementById('svc-file-viewer-open');

    const serviceFileViewerTitle =
        document.getElementById('svc-file-viewer-title');

    let serviceViewerPushedHistory = false;

    function resetServiceFileViewer() {
        if (serviceFileViewerImage) {
            serviceFileViewerImage.hidden = true;
            serviceFileViewerImage.src = '';
        }

        if (serviceFileViewerFrame) {
            serviceFileViewerFrame.hidden = true;
            serviceFileViewerFrame.src = 'about:blank';
        }

        if (serviceFileViewerFallback) {
            serviceFileViewerFallback.hidden = true;
        }

        if (serviceFileViewerOpen) {
            serviceFileViewerOpen.href = '#';
        }
    }

    function openServiceFileViewer(
        source,
        type = 'file',
        title = 'Visualização'
    ) {
        if (!serviceFileViewer || !source) {
            return;
        }

        resetServiceFileViewer();

        if (serviceFileViewerTitle) {
            serviceFileViewerTitle.textContent =
                title || 'Visualização';
        }

        if (type === 'image' && serviceFileViewerImage) {
            serviceFileViewerImage.src = source;
            serviceFileViewerImage.hidden = false;
        } else if (type === 'pdf' && serviceFileViewerFrame) {
            serviceFileViewerFrame.src = source;
            serviceFileViewerFrame.hidden = false;
        } else if (serviceFileViewerFallback) {
            serviceFileViewerFallback.hidden = false;

            if (serviceFileViewerOpen) {
                serviceFileViewerOpen.href = source;
            }
        }

        if (!serviceFileViewer.hasAttribute('open')) {
            if (
                typeof serviceFileViewer.showModal
                === 'function'
            ) {
                serviceFileViewer.showModal();
            } else {
                serviceFileViewer.setAttribute('open', '');
            }
        }

        if (!history.state?.svcFileViewer) {
            history.pushState(
                {
                    ...(history.state || {}),
                    svcFileViewer: true,
                },
                '',
                window.location.href
            );

            serviceViewerPushedHistory = true;
        }
    }

    function closeServiceFileViewerDirect() {
        if (!serviceFileViewer) {
            return;
        }

        if (
            typeof serviceFileViewer.close === 'function'
            && serviceFileViewer.open
        ) {
            serviceFileViewer.close();
        } else {
            serviceFileViewer.removeAttribute('open');
        }

        resetServiceFileViewer();
        serviceViewerPushedHistory = false;
    }

    function requestCloseServiceFileViewer() {
        if (
            serviceViewerPushedHistory
            && history.state?.svcFileViewer
        ) {
            history.back();
            return;
        }

        closeServiceFileViewerDirect();
    }

    function bindServicePreviewTriggers(root = document) {
        root
            .querySelectorAll(
                '.svc-preview-trigger:not([data-preview-bound])'
            )
            .forEach(trigger => {
                trigger.dataset.previewBound = '1';

                trigger.addEventListener(
                    'click',
                    event => {
                        event.preventDefault();

                        openServiceFileViewer(
                            trigger.dataset.previewUrl,
                            trigger.dataset.previewType || 'file',
                            trigger.dataset.previewTitle || 'Visualização'
                        );
                    }
                );
            });
    }

    function bindServiceImagePreview(
        image,
        title = 'Prévia da imagem',
        sourceOverride = null
    ) {
        if (!image) {
            return;
        }

        image.setAttribute('tabindex', '0');
        image.setAttribute('role', 'button');
        image.setAttribute('aria-label', 'Ampliar imagem');

        const open = () => {
            openServiceFileViewer(
                sourceOverride || image.currentSrc || image.src,
                'image',
                title
            );
        };

        image.addEventListener('click', event => {
            event.preventDefault();
            open();
        });

        image.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                open();
            }
        });
    }

    bindServicePreviewTriggers();

    document
        .querySelectorAll(
            '.svc-file-preview img'
        )
        .forEach(image => {
            if (!image.closest('.svc-preview-trigger')) {
                bindServiceImagePreview(
                    image,
                    image.alt || 'Prévia da imagem'
                );
            }
        });

    document
        .querySelector('[data-file-viewer-close]')
        ?.addEventListener(
            'click',
            requestCloseServiceFileViewer
        );

    serviceFileViewer?.addEventListener(
        'cancel',
        event => {
            event.preventDefault();
            requestCloseServiceFileViewer();
        }
    );

    serviceFileViewer?.addEventListener(
        'click',
        event => {
            if (event.target === serviceFileViewer) {
                requestCloseServiceFileViewer();
            }
        }
    );

    window.addEventListener(
        'popstate',
        () => {
            if (serviceFileViewer?.hasAttribute('open')) {
                closeServiceFileViewerDirect();
            }
        }
    );

    const SERVICE_DRAFT_DB_NAME =
        'sgc-service-drafts';

    const SERVICE_DRAFT_DB_VERSION =
        1;

    const SERVICE_DRAFT_EVIDENCE_STORE =
        'evidenceFiles';

    function serviceDraftEvidenceId(input) {
        if (!serviceLocalKey || !input?.name) {
            return '';
        }

        return `${serviceLocalKey}:${input.name}`;
    }

    function openServiceDraftDb() {
        return new Promise((resolve, reject) => {
            if (!('indexedDB' in window)) {
                reject(
                    new Error(
                        'IndexedDB indisponível'
                    )
                );
                return;
            }

            const request =
                indexedDB.open(
                    SERVICE_DRAFT_DB_NAME,
                    SERVICE_DRAFT_DB_VERSION
                );

            request.onupgradeneeded = () => {
                const db = request.result;

                if (
                    !db.objectStoreNames.contains(
                        SERVICE_DRAFT_EVIDENCE_STORE
                    )
                ) {
                    const store =
                        db.createObjectStore(
                            SERVICE_DRAFT_EVIDENCE_STORE,
                            {
                                keyPath: 'id',
                            }
                        );

                    store.createIndex(
                        'draftKey',
                        'draftKey',
                        {
                            unique: false,
                        }
                    );
                }
            };

            request.onsuccess = () => {
                resolve(request.result);
            };

            request.onerror = () => {
                reject(
                    request.error
                    || new Error(
                        'Falha ao abrir cache local'
                    )
                );
            };
        });
    }

    async function saveServiceDraftEvidenceFile(
        input,
        file
    ) {
        const id =
            serviceDraftEvidenceId(input);

        if (!id || !file) {
            return;
        }

        try {
            const db =
                await openServiceDraftDb();

            await new Promise(
                (resolve, reject) => {
                    const transaction =
                        db.transaction(
                            SERVICE_DRAFT_EVIDENCE_STORE,
                            'readwrite'
                        );

                    transaction
                        .objectStore(
                            SERVICE_DRAFT_EVIDENCE_STORE
                        )
                        .put({
                            id,
                            draftKey:
                                serviceLocalKey,
                            inputName:
                                input.name,
                            fileName:
                                file.name,
                            type:
                                file.type,
                            lastModified:
                                file.lastModified
                                || Date.now(),
                            blob:
                                file,
                            savedAt:
                                Date.now(),
                        });

                    transaction.oncomplete =
                        () => resolve();

                    transaction.onerror =
                        () => reject(
                            transaction.error
                        );
                }
            );

            db.close();
        } catch (error) {
            /*
             * Cache local é uma melhoria de resiliência.
             * Falha nele não deve impedir o envio normal.
             */
        }
    }

    async function removeServiceDraftEvidenceFile(
        input
    ) {
        const id =
            serviceDraftEvidenceId(input);

        if (!id) {
            return;
        }

        try {
            const db =
                await openServiceDraftDb();

            await new Promise(
                (resolve, reject) => {
                    const transaction =
                        db.transaction(
                            SERVICE_DRAFT_EVIDENCE_STORE,
                            'readwrite'
                        );

                    transaction
                        .objectStore(
                            SERVICE_DRAFT_EVIDENCE_STORE
                        )
                        .delete(id);

                    transaction.oncomplete =
                        () => resolve();

                    transaction.onerror =
                        () => reject(
                            transaction.error
                        );
                }
            );

            db.close();
        } catch (error) {}
    }

    async function clearServiceDraftEvidenceFiles() {
        if (!serviceLocalKey) {
            return;
        }

        try {
            const db =
                await openServiceDraftDb();

            await new Promise(
                (resolve, reject) => {
                    const transaction =
                        db.transaction(
                            SERVICE_DRAFT_EVIDENCE_STORE,
                            'readwrite'
                        );

                    const store =
                        transaction.objectStore(
                            SERVICE_DRAFT_EVIDENCE_STORE
                        );

                    const index =
                        store.index('draftKey');

                    const request =
                        index.openCursor(
                            IDBKeyRange.only(
                                serviceLocalKey
                            )
                        );

                    request.onsuccess = () => {
                        const cursor =
                            request.result;

                        if (!cursor) {
                            return;
                        }

                        cursor.delete();
                        cursor.continue();
                    };

                    transaction.oncomplete =
                        () => resolve();

                    transaction.onerror =
                        () => reject(
                            transaction.error
                        );
                }
            );

            db.close();
        } catch (error) {}
    }

    const SERVICE_ALLOWED_IMAGE_EXTENSIONS =
        new Set([
            'jpg',
            'jpeg',
            'png',
            'webp',
        ]);

    const SERVICE_ALLOWED_IMAGE_TYPES =
        new Set([
            'image/jpeg',
            'image/png',
            'image/webp',
        ]);

    function serviceFileExtension(file) {
        const name =
            String(
                file?.name
                || ''
            );

        const dotIndex =
            name.lastIndexOf('.');

        return dotIndex >= 0
            ? name
                .slice(dotIndex + 1)
                .toLowerCase()
            : '';
    }

    function isServiceEvidenceImage(file) {
        if (!file) {
            return false;
        }

        return (
            SERVICE_ALLOWED_IMAGE_EXTENSIONS
                .has(
                    serviceFileExtension(file)
                )
            || SERVICE_ALLOWED_IMAGE_TYPES
                .has(
                    String(
                        file.type
                        || ''
                    ).toLowerCase()
                )
        );
    }

    function isServiceEvidencePdf(file) {
        if (!file) {
            return false;
        }

        return (
            serviceFileExtension(file) === 'pdf'
            || String(
                file.type
                || ''
            ).toLowerCase()
                === 'application/pdf'
        );
    }

    function validateServiceEvidenceFile(
        input,
        file
    ) {
        if (!file) {
            return {
                valid: false,
                message: 'Nenhum arquivo selecionado.',
            };
        }

        const extension =
            serviceFileExtension(file);

        const type =
            String(
                file.type
                || ''
            ).toLowerCase();

        const isVideo =
            type.startsWith('video/')
            || [
                'mp4',
                'mov',
                'm4v',
                'avi',
                'mkv',
                'webm',
                '3gp',
                '3gpp',
            ].includes(extension);

        if (isVideo) {
            return {
                valid: false,
                message:
                    'Vídeos não são permitidos. Escolha uma foto ou imagem.',
            };
        }

        const allowedKind =
            input?.dataset.allowedKind
            || 'image';

        const isImage =
            isServiceEvidenceImage(file);

        const isPdf =
            isServiceEvidencePdf(file);

        const selectedMime = isPdf
            ? 'application/pdf'
            : (file.type === 'image/jpg' ? 'image/jpeg' : file.type);
        const allowedMimes = (input?.dataset.allowedMimes || '').split(',').filter(Boolean);
        if (allowedMimes.length && !allowedMimes.includes(selectedMime)) {
            return { valid: false, message: 'Formato não permitido para este comprovante. Escolha um dos formatos indicados no campo.' };
        }

        if (
            allowedKind === 'image'
            && !isImage
        ) {
            return {
                valid: false,
                message:
                    'Este campo aceita somente JPG, JPEG, PNG ou WebP.',
            };
        }

        if (
            allowedKind === 'image_or_pdf'
            && !isImage
            && !isPdf
        ) {
            return {
                valid: false,
                message:
                    'Escolha JPG, JPEG, PNG, WebP ou PDF.',
            };
        }

        return {
            valid: true,
            message: '',
        };
    }

    function clearEvidenceFileError(input) {
        const wrapper =
            input?.closest(
                '.svc-evidence-field'
            );

        wrapper?.classList.remove(
            'has-evidence-error'
        );

        wrapper
            ?.querySelector(
                '.svc-evidence-file-error'
            )
            ?.remove();
    }

    function showEvidenceFileError(
        input,
        message
    ) {
        const wrapper =
            input?.closest(
                '.svc-evidence-field'
            );

        if (!wrapper) {
            return;
        }

        wrapper.classList.add(
            'has-evidence-error'
        );

        let error =
            wrapper.querySelector(
                '.svc-evidence-file-error'
            );

        if (!error) {
            error =
                document.createElement(
                    'small'
                );

            error.className =
                'svc-evidence-file-error';

            const picker =
                wrapper.querySelector(
                    '.svc-evidence-picker'
                );

            if (picker) {
                picker.insertAdjacentElement(
                    'afterend',
                    error
                );
            } else {
                wrapper.appendChild(error);
            }
        }

        error.innerHTML = `
            <i class="ph-fill ph-warning-circle"></i>
            ${escapeHtml(message)}
        `;
    }

    function setEvidenceInputFile(
        input,
        file
    ) {
        if (!input || !file) {
            return false;
        }

        try {
            const transfer =
                new DataTransfer();

            transfer.items.add(file);
            input.files = transfer.files;

            return true;
        } catch (error) {
            return false;
        }
    }

    function evidenceSelectionFor(input) {
        const id =
            input?.dataset.selection;

        return id
            ? document.getElementById(id)
            : null;
    }

    function updateEvidenceSelection(
        input,
        {
            saved = false,
            restored = false,
        } = {}
    ) {
        const selection =
            evidenceSelectionFor(input);

        if (!selection) {
            return;
        }

        const file =
            input.files?.[0];

        selection.classList.toggle(
            'is-selected',
            Boolean(file)
        );

        selection.classList.toggle(
            'is-saved',
            saved
            || input.dataset.evidenceSaved === '1'
        );

        if (file) {
            selection.innerHTML = `
                <i class="ph-fill ph-check-circle"></i>
                ${escapeHtml(file.name)}
                ${restored ? ' · recuperado do rascunho' : ''}
            `;
            return;
        }

        if (
            saved
            || input.dataset.evidenceSaved === '1'
        ) {
            selection.innerHTML = `
                <i class="ph-fill ph-check-circle"></i>
                Arquivo já salvo
            `;
            return;
        }

        selection.textContent =
            'Nenhum novo arquivo selecionado';
    }

    async function restoreServiceDraftEvidenceFiles(
        root = document
    ) {
        if (!serviceLocalKey) {
            return;
        }

        let db;

        try {
            db =
                await openServiceDraftDb();
        } catch (error) {
            return;
        }

        const inputs = [
            ...root.querySelectorAll(
                '.svc-evidence-input'
            ),
        ];

        for (const input of inputs) {
            if (input.files?.length) {
                updateEvidenceSelection(input);
                continue;
            }

            const id =
                serviceDraftEvidenceId(input);

            if (!id) {
                continue;
            }

            const record =
                await new Promise(resolve => {
                    const transaction =
                        db.transaction(
                            SERVICE_DRAFT_EVIDENCE_STORE,
                            'readonly'
                        );

                    const request =
                        transaction
                            .objectStore(
                                SERVICE_DRAFT_EVIDENCE_STORE
                            )
                            .get(id);

                    request.onsuccess =
                        () => resolve(
                            request.result
                            || null
                        );

                    request.onerror =
                        () => resolve(null);
                });

            if (!record?.blob) {
                updateEvidenceSelection(
                    input,
                    {
                        saved:
                            input.dataset.evidenceSaved
                            === '1',
                    }
                );
                continue;
            }

            const restoredFile =
                new File(
                    [record.blob],
                    record.fileName
                    || 'evidencia',
                    {
                        type:
                            record.type
                            || record.blob.type
                            || 'application/octet-stream',
                        lastModified:
                            record.lastModified
                            || Date.now(),
                    }
                );

            const restoredValidation =
                validateServiceEvidenceFile(
                    input,
                    restoredFile
                );

            if (!restoredValidation.valid) {
                await removeServiceDraftEvidenceFile(
                    input
                );
                continue;
            }

            if (
                !setEvidenceInputFile(
                    input,
                    restoredFile
                )
            ) {
                continue;
            }

            const box =
                document.getElementById(
                    input.dataset.preview
                );

            if (box) {
                renderOriginalFile(
                    box,
                    restoredFile
                );
            }

            updateEvidenceSelection(
                input,
                {
                    restored: true,
                }
            );
        }

        db.close();
    }

    function validateServiceEvidenceInputs(
        form
    ) {
        let firstInvalid = null;

        form
            .querySelectorAll(
                '.svc-evidence-input'
            )
            .forEach(input => {
                const wrapper =
                    input.closest(
                        '.svc-evidence-field'
                    );

                wrapper?.classList.remove(
                    'has-evidence-error'
                );

                if (
                    input.disabled
                    || wrapper?.hidden
                    || input.dataset.required !== '1'
                ) {
                    return;
                }

                const hasNewFile =
                    Boolean(
                        input.files?.length
                    );

                const hasSavedFile =
                    input.dataset.evidenceSaved
                    === '1';

                if (
                    !hasNewFile
                    && !hasSavedFile
                ) {
                    wrapper?.classList.add(
                        'has-evidence-error'
                    );

                    firstInvalid ??=
                        input;
                }
            });

        if (!firstInvalid) {
            return true;
        }

        const wrapper =
            firstInvalid.closest(
                '.svc-evidence-field'
            );

        wrapper?.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        });

        const fileButton =
            wrapper?.querySelector(
                '[data-open-file-picker]'
            );

        fileButton?.focus({
            preventScroll: true,
        });

        return false;
    }

    function showServiceReloadOverlay(
        title = 'Atualizando ordem…',
        copy = 'Salvando o novo estado e recarregando a tela.'
    ) {
        if (!serviceReloadOverlay) {
            return;
        }

        if (serviceReloadTitle) {
            serviceReloadTitle.textContent =
                title;
        }

        if (serviceReloadCopy) {
            serviceReloadCopy.textContent =
                copy;
        }

        serviceReloadOverlay.hidden = false;
    }

    document.addEventListener(
        'click',
        async event => {
            const fileButton =
                event.target.closest(
                    '[data-open-file-picker]'
                );

            if (fileButton) {
                const target =
                    document.getElementById(
                        fileButton.dataset
                            .openFilePicker
                    );

                target?.click();
                return;
            }

            const cameraButton =
                event.target.closest(
                    '[data-open-camera]'
                );

            if (cameraButton) {
                const cameraInput =
                    document.getElementById(
                        cameraButton.dataset
                            .openCamera
                    );

                const evidenceInput =
                    document.getElementById(
                        cameraInput?.dataset
                            .targetInput
                    );

                const nativeCamera =
                    window.Capacitor?.Plugins
                        ?.NativeCamera;

                if (
                    window.Capacitor
                        ?.isNativePlatform?.()
                    && nativeCamera?.takePhoto
                    && evidenceInput
                ) {
                    cameraButton.disabled = true;

                    try {
                        const capture =
                            await nativeCamera
                                .takePhoto();

                        const blob =
                            await fetch(
                                capture.dataUrl
                            ).then(
                                response => response.blob()
                            );

                        const file = new File(
                            [blob],
                            capture.fileName
                                || 'evidencia.jpg',
                            {
                                type:
                                    capture.mimeType
                                    || 'image/jpeg',
                            }
                        );

                        if (
                            setEvidenceInputFile(
                                evidenceInput,
                                file
                            )
                        ) {
                            evidenceInput.dispatchEvent(
                                new Event(
                                    'change',
                                    {bubbles: true}
                                )
                            );
                        }
                    } catch (error) {
                        if (
                            error?.code
                            !== 'CAMERA_CANCELLED'
                        ) {
                            window.appToast?.(
                                'A câmera nativa não respondeu. Abrindo a câmera compatível do aparelho.',
                                'warning'
                            );
                            cameraInput?.click();
                        }
                    } finally {
                        cameraButton.disabled = false;
                    }

                    return;
                }

                cameraInput?.click();
            }
        }
    );

    document.addEventListener(
        'change',
        event => {
            const cameraInput =
                event.target.closest(
                    '.svc-evidence-camera-input'
                );

            if (!cameraInput) {
                return;
            }

            const file =
                cameraInput.files?.[0];

            const target =
                document.getElementById(
                    cameraInput.dataset
                        .targetInput
                );

            if (file && target) {
                const validation =
                    validateServiceEvidenceFile(
                        target,
                        file
                    );

                if (!validation.valid) {
                    showEvidenceFileError(
                        target,
                        validation.message
                    );

                    cameraInput.value = '';
                    return;
                }

                clearEvidenceFileError(target);

                if (
                    setEvidenceInputFile(
                        target,
                        file
                    )
                ) {
                    target.dispatchEvent(
                        new Event(
                            'change',
                            {
                                bubbles: true,
                            }
                        )
                    );
                }
            }

            cameraInput.value = '';
        }
    );

    async function submitServiceForm(form, {draft = false} = {}) {
        if (
            !draft
            && !validateServiceEvidenceInputs(form)
        ) {
            const feedback = feedbackFor(form);

            feedback.className =
                'svc-alert danger svc-async-feedback';

            feedback.innerHTML = `
                <span class="svc-alert-icon">
                    <i class="ph-fill ph-warning-circle"></i>
                </span>
                <div>
                    <strong>Falta uma evidência obrigatória.</strong>
                    <br>
                    <small>
                        Escolha um arquivo ou tire uma foto no campo destacado.
                    </small>
                </div>
            `;

            feedback.hidden = false;
            return;
        }

        if (!draft && !form.reportValidity()) {
            return;
        }

        let navigating = false;
        const buttons = [...form.querySelectorAll('button:enabled')];
        const activeButton = draft ? form.querySelector('[data-save-draft]') : form.querySelector('[type="submit"]');
        const originalLabel = activeButton?.innerHTML;
        const loadingLabel = draft ? 'Salvando rascunho…' : 'Enviando dados…';
        if (activeButton) activeButton.innerHTML = '<i class="ph ph-spinner-gap svc-save-spinner" aria-hidden="true"></i> ' + loadingLabel;
        const feedback = feedbackFor(form);
        buttons.forEach(button => button.disabled = true);
        feedback.className = 'svc-alert svc-async-feedback';
        feedback.textContent = loadingLabel;
        feedback.hidden = false;

        try {
            const data = new FormData(form);
            if (draft) data.set('_method', 'PUT');
            const response = await fetch(draft ? serviceDraftUrl : form.action, {
                method: 'POST', body: data, credentials: 'same-origin', globalLoader: false,
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            });
            const payload = await response.json().catch(() => ({message: 'O servidor retornou uma resposta inválida.'}));
            if (!response.ok) {
                const messages = payload.errors ? Object.values(payload.errors).flat() : [payload.message || 'Não foi possível salvar.'];
                showAsyncErrors(form, feedback, messages, payload.errors || {});
                return;
            }

            feedback.className =
                'svc-alert svc-async-feedback';

            feedback.innerHTML = `
                <span class="svc-alert-icon">
                    <i class="ph-fill ph-check-circle"></i>
                </span>
                <div>
                    <strong>
                        ${escapeHtml(payload.message || 'Dados salvos.')}
                    </strong>
                    <br>
                    <small>
                        ${draft
                            ? 'Rascunho salvo com segurança.'
                            : 'Atualizando o estado da ordem…'}
                    </small>
                </div>
            `;

            await updateEvidencePreviews(
                form,
                payload.evidences || []
            );

            /*
             * Se o servidor persistiu a evidência, a referência
             * deixa de depender do FileList local.
             */
            form
                .querySelectorAll(
                    '.svc-evidence-input'
                )
                .forEach(input => {
                    if (
                        input.dataset.evidenceSaved
                        === '1'
                    ) {
                        input.value = '';
                        updateEvidenceSelection(
                            input,
                            {
                                saved: true,
                            }
                        );
                    }
                });

            if (serviceLocalKey) {
                localStorage.removeItem(
                    serviceLocalKey
                );
            }

            /*
             * Toda ação não-rascunho é uma transição de estado
             * nesta tela. Recarrega por padrão, salvo se o backend
             * explicitamente responder reload:false.
             */
            const shouldReload =
                draft
                    ? Boolean(payload.reload)
                    : payload.reload !== false;

            if (!draft) {
                await clearServiceDraftEvidenceFiles();
            }

            if (shouldReload) {
                navigating = true;

                showServiceReloadOverlay(
                    payload.message
                    || 'Atualizando ordem…',
                    'Abrindo a ordem atualizada…'
                );

                window.location.assign(payload.url || window.location.href);
            }
        } catch (error) {
            showAsyncErrors(form, feedback, ['Falha de conexão. Os dados continuam nesta tela; tente novamente.'], {});
        } finally {
            if (!navigating) {
                if (activeButton) activeButton.innerHTML = originalLabel;
                buttons.forEach(
                    button => {
                        button.disabled = false;
                    }
                );
            }
        }
    }

    function feedbackFor(form) {
        let feedback = form.querySelector('.svc-async-feedback');
        if (!feedback) {
            feedback = document.createElement('div'); feedback.className = 'svc-alert svc-async-feedback'; feedback.hidden = true;
            feedback.setAttribute('role', 'status');
            form.insertBefore(feedback, form.querySelector('.svc-form-actions'));
        }
        return feedback;
    }

    function showAsyncErrors(form, feedback, messages, errors) {
        feedback.className = 'svc-alert danger svc-async-feedback';
        feedback.innerHTML = `<span class="svc-alert-icon"><i class="ph-fill ph-warning-circle"></i></span><div><strong>Não foi possível concluir.</strong><ul style="margin:.35rem 0 0;padding-left:1.15rem">${messages.map(message => `<li>${escapeHtml(message)}</li>`).join('')}</ul><small>Corrija somente os itens indicados. Tudo o que foi preenchido continua na tela.</small></div>`;
        form.querySelectorAll('[aria-invalid="true"]').forEach(field => field.removeAttribute('aria-invalid'));
        let first = null;
        Object.keys(errors).forEach(key => {
            const simple = key.replace(/^values\./, '').replace(/^evidences\./, '');
            const field = form.querySelector(`[name="values[${CSS.escape(simple)}]"], [name="evidences[${CSS.escape(simple)}]"]`);
            if (field) { field.setAttribute('aria-invalid', 'true'); first ||= field; }
        });
        (first || feedback).scrollIntoView({behavior: 'smooth', block: 'center'});
        first?.focus({preventScroll: true});
    }

    async function updateEvidencePreviews(form, evidences) {
        for (const item of evidences) {
            const input = form.querySelector(
                `[name="evidences[${CSS.escape(item.field_key)}]"]`
            );

            const box = input
                ? document.getElementById(input.dataset.preview)
                : null;

            if (!box) {
                return;
            }

            const name =
                escapeHtml(item.name || 'Evidência enviada');

            const url =
                escapeHtml(item.url || '');

            const mime =
                String(item.mime_type || '');

            const previewType =
                mime.startsWith('image/')
                    ? 'image'
                    : (
                        mime === 'application/pdf'
                            ? 'pdf'
                            : 'file'
                    );

            if (previewType === 'image') {
                box.innerHTML = `
                    <button
                        type="button"
                        class="svc-image-preview-button svc-preview-trigger"
                        data-preview-url="${url}"
                        data-preview-type="image"
                        data-preview-title="${name}"
                    >
                        <img
                            src="${url}"
                            alt="Prévia de ${name}"
                        >
                        <span class="svc-image-preview-hint">
                            <i class="ph-fill ph-arrows-out"></i>
                            Ampliar
                        </span>
                    </button>
                `;
            } else {
                box.innerHTML = `
                    <button
                        type="button"
                        class="svc-table-link svc-preview-trigger"
                        data-preview-url="${url}"
                        data-preview-type="${previewType}"
                        data-preview-title="${name}"
                    >
                        <i class="ph-fill ph-eye"></i>
                        Visualizar arquivo
                    </button>
                `;
            }

            input.dataset.evidenceSaved = '1';

            input
                .closest('.svc-evidence-field')
                ?.classList.remove(
                    'has-evidence-error'
                );

            updateEvidenceSelection(
                input,
                {
                    saved: true,
                }
            );

            await removeServiceDraftEvidenceFile(
                input
            );

            bindServicePreviewTriggers(box);
        }
    }

    document.addEventListener(
        'DOMContentLoaded',
        async () => {
            bindServicePreviewTriggers();

            /*
             * Se a ordem já chegou ao estado final, não há motivo
             * para manter rascunho ou arquivos temporários locais.
             */
            if (
                serviceExecutionStatus === 'validated'
            ) {
                if (serviceLocalKey) {
                    localStorage.removeItem(
                        serviceLocalKey
                    );
                }

                await clearServiceDraftEvidenceFiles();
            }

            document.querySelectorAll('[data-async-service-form]').forEach(form => {
                form.addEventListener('submit', event => { event.preventDefault(); submitServiceForm(form); });
                form.querySelector('[data-save-draft]')?.addEventListener('click', () => submitServiceForm(form, {draft: true}));
            });

            const executionForm = document.getElementById('execution-form');
            if (executionForm) {
                try {
                    const saved = serviceLocalKey
                        ? JSON.parse(
                            localStorage.getItem(serviceLocalKey)
                            || '{}'
                        )
                        : {};
                    Object.entries(saved).forEach(([name, value]) => {
                        const field = executionForm.elements.namedItem(name);
                        if (field && field.type !== 'file') {
                            field.value = value;
                            if (field.closest('[data-meter-pauses]')) field.dispatchEvent(new Event('restore-pauses'));
                        }
                    });
                } catch (error) {
                    if (serviceLocalKey) {
                        localStorage.removeItem(serviceLocalKey);
                    }
                }
                const remember = () => {
                    const values = {};
                    executionForm.querySelectorAll('[name^="values["]').forEach(field => { if (!field.disabled) values[field.name] = field.value; });
                    if (serviceLocalKey) {
                        localStorage.setItem(
                            serviceLocalKey,
                            JSON.stringify(values)
                        );
                    }
                };
                executionForm.addEventListener('input', remember);
                executionForm.addEventListener('change', remember);
            }

            const syncConditions = () => {
                document.querySelectorAll('[data-condition]').forEach(wrapper => {
                    let rule = null; try { rule = JSON.parse(wrapper.dataset.condition || 'null'); } catch (error) {}
                    if (!rule?.field) { wrapper.hidden = false; return; }
                    const source = document.querySelector(`[name="values[${CSS.escape(rule.field)}]"]`);
                    const actual = source?.value; const expected = rule.value;
                    const visible = ({equals:actual == expected, not_equals:actual != expected, is_true:['1','true',1,true].includes(actual), is_false:!['1','true',1,true].includes(actual), greater_than:Number(actual)>Number(expected), less_than:Number(actual)<Number(expected)})[rule.operator || 'equals'] ?? false;
                    wrapper.hidden = !visible;
                    wrapper
                        .querySelectorAll(
                            'input,select,textarea,button'
                        )
                        .forEach(
                            field => {
                                field.disabled =
                                    !visible;
                            }
                        );
                });
            };
            document.addEventListener('input', syncConditions); document.addEventListener('change', syncConditions); syncConditions();

            /*
             * Mantém a otimização local das imagens antes do
             * upload. Em caso de incompatibilidade do navegador,
             * o arquivo original permanece selecionado.
             */
            document
                .querySelectorAll(
                    '.svc-evidence-input'
                )
                .forEach(input => {
                    input.addEventListener(
                        'change',
                        async () => {
                            const file =
                                input.files?.[0];

                            if (file) {
                                const validation =
                                    validateServiceEvidenceFile(
                                        input,
                                        file
                                    );

                                if (!validation.valid) {
                                    input.value = '';

                                    showEvidenceFileError(
                                        input,
                                        validation.message
                                    );

                                    updateEvidenceSelection(
                                        input
                                    );

                                    return;
                                }

                                clearEvidenceFileError(
                                    input
                                );
                            }

                            const box =
                                document.getElementById(
                                    input.dataset.preview
                                );

                            if (!file || !box) {
                                return;
                            }

                            if (
                                !isServiceEvidenceImage(
                                    file
                                )
                            ) {
                                if (box.dataset.objectUrl) {
                                    URL.revokeObjectURL(
                                        box.dataset.objectUrl
                                    );
                                }

                                const objectUrl =
                                    URL.createObjectURL(file);

                                box.dataset.objectUrl =
                                    objectUrl;

                                const previewType =
                                    isServiceEvidencePdf(file)
                                        ? 'pdf'
                                        : 'file';

                                box.innerHTML = `
                                    <button
                                        type="button"
                                        class="svc-table-link svc-preview-trigger"
                                        data-preview-url="${escapeHtml(objectUrl)}"
                                        data-preview-type="${previewType}"
                                        data-preview-title="${escapeHtml(file.name)}"
                                    >
                                        <i class="ph-fill ph-eye"></i>
                                        Visualizar ${previewType === 'pdf' ? 'PDF' : 'arquivo'}
                                    </button>
                                `;

                                bindServicePreviewTriggers(box);

                                await saveServiceDraftEvidenceFile(
                                    input,
                                    file
                                );

                                updateEvidenceSelection(
                                    input
                                );

                                input.dataset.evidenceSaved =
                                    '0';

                                return;
                            }

                            try {
                                const bitmap =
                                    await createImageBitmap(
                                        file
                                    );

                                const scale =
                                    Math.min(
                                        1,
                                        2048
                                        / Math.max(
                                            bitmap.width,
                                            bitmap.height
                                        )
                                    );

                                const canvas =
                                    document.createElement(
                                        'canvas'
                                    );

                                canvas.width =
                                    Math.round(
                                        bitmap.width
                                        * scale
                                    );

                                canvas.height =
                                    Math.round(
                                        bitmap.height
                                        * scale
                                    );

                                const context =
                                    canvas.getContext('2d');

                                if (!context) {
                                    throw new Error(
                                        'Canvas indisponível'
                                    );
                                }

                                context.drawImage(
                                    bitmap,
                                    0,
                                    0,
                                    canvas.width,
                                    canvas.height
                                );

                                canvas.toBlob(
                                    blob => {
                                        const canUseWebp = (input.dataset.allowedMimes || '').split(',').includes('image/webp');
                                        if (!canUseWebp || blob?.type !== 'image/webp' || blob.size >= file.size || blob.size > 230 * 1024) {
                                            renderOriginalFile(
                                                box,
                                                file
                                            );
                                            input.dataset.evidenceSaved = '0';
                                            saveServiceDraftEvidenceFile(input, file);
                                            updateEvidenceSelection(input);

                                            return;
                                        }

                                        try {
                                            const optimized =
                                                new File(
                                                    [blob],
                                                    file.name.replace(
                                                        /\.[^.]+$/,
                                                        ''
                                                    )
                                                    + '.webp',
                                                    {
                                                        type:
                                                            'image/webp',
                                                    }
                                                );

                                            const transfer =
                                                new DataTransfer();

                                            transfer.items.add(
                                                optimized
                                            );

                                            input.files =
                                                transfer.files;
                                        } catch (error) {
                                            /*
                                             * Se DataTransfer/File
                                             * não permitirem troca,
                                             * mantém o original.
                                             */
                                        }

                                        box.innerHTML = '';

                                        const image =
                                            document.createElement(
                                                'img'
                                            );

                                        if (box.dataset.objectUrl) {
                                            URL.revokeObjectURL(
                                                box.dataset.objectUrl
                                            );
                                        }

                                        const objectUrl =
                                            URL.createObjectURL(blob);

                                        box.dataset.objectUrl =
                                            objectUrl;

                                        image.src = objectUrl;
                                        image.alt =
                                            'Prévia da evidência';

                                        box.appendChild(image);

                                        bindServiceImagePreview(
                                            image,
                                            file.name,
                                            objectUrl
                                        );

                                        input.dataset.evidenceSaved =
                                            '0';

                                        const cachedFile =
                                            input.files?.[0]
                                            || file;

                                        saveServiceDraftEvidenceFile(
                                            input,
                                            cachedFile
                                        );

                                        updateEvidenceSelection(
                                            input
                                        );
                                    },
                                    'image/webp',
                                    .85
                                );
                            } catch (error) {
                                renderOriginalFile(
                                    box,
                                    file
                                );

                                input.dataset.evidenceSaved =
                                    '0';

                                await saveServiceDraftEvidenceFile(
                                    input,
                                    file
                                );

                                updateEvidenceSelection(
                                    input
                                );
                            }
                        }
                    );
                });

            await restoreServiceDraftEvidenceFiles(
                document
            );
        }
    );

    function renderOriginalFile(
        box,
        file
    ) {
        if (!isServiceEvidenceImage(file)) {
            if (box.dataset.objectUrl) {
                URL.revokeObjectURL(box.dataset.objectUrl);
            }

            const objectUrl =
                URL.createObjectURL(file);

            box.dataset.objectUrl =
                objectUrl;

            const previewType =
                isServiceEvidencePdf(file)
                    ? 'pdf'
                    : 'file';

            box.innerHTML = `
                <button
                    type="button"
                    class="svc-table-link svc-preview-trigger"
                    data-preview-url="${escapeHtml(objectUrl)}"
                    data-preview-type="${previewType}"
                    data-preview-title="${escapeHtml(file.name)}"
                >
                    <i class="ph-fill ph-eye"></i>
                    Visualizar arquivo
                </button>
            `;

            bindServicePreviewTriggers(box);
            return;
        }

        const reader = new FileReader();

        reader.addEventListener(
            'load',
            () => {
                box.innerHTML = '';

                const image =
                    document.createElement('img');

                image.src =
                    String(reader.result || '');

                image.alt =
                    `Prévia de ${file.name}`;

                box.appendChild(image);

                bindServiceImagePreview(
                    image,
                    file.name,
                    image.src
                );
            },
            {once: true}
        );

        reader.readAsDataURL(file);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(
                /[&<>"']/g,
                character => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;',
                })[character]
            );
    }
</script>
@endsection
