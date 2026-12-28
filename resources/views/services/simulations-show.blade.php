@extends('layouts.campo')

@section('title', 'Resultado da simulação')
@section('page-title', $simulation->name)
@section('page-subtitle', 'Resultado descartável do motor de serviços; nenhum lançamento real foi criado.')
@section('user-role', 'Administração · ambiente de teste')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'simulations',
        $tenantSlug
    );

    $result = $simulation->result ?? [];
    $diagnostics = $simulation->diagnostics ?? [];

    $isSuccess =
        $simulation->status === 'success';

    $statusMeta = $isSuccess
        ? [
            'label' => 'Simulação concluída',
            'description' => 'A configuração passou pelo motor de serviços.',
            'class' => 'success',
            'icon' => 'ph-check-circle',
        ]
        : [
            'label' => 'Configuração requer correção',
            'description' => 'A tentativa foi revertida e nenhum lançamento real foi criado.',
            'class' => 'error',
            'icon' => 'ph-warning-circle',
        ];

    $receivableLines =
        collect($result['receivable'] ?? []);

    $payableLines =
        collect($result['payable'] ?? []);

    $expectedObligations =
        collect($result['expected_obligations'] ?? []);

    $requiredEvidence =
        collect($diagnostics['required_evidence'] ?? []);

    $errors =
        collect(
            \Illuminate\Support\Arr::flatten(
                $diagnostics['errors'] ?? []
            )
        )
        ->filter()
        ->values();

    $simulationValues =
        collect($simulation->values ?? []);
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="simulation-result">
    <header class="sr-head">
        <div class="sr-head-main">
            <span
                class="sr-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-flask"></i>
            </span>

            <div class="sr-head-copy">
                <small>Resultado da simulação</small>

                <h1>{{ $simulation->name }}</h1>

                <div class="sr-head-meta">
                    <span>
                        <i class="ph-duotone ph-wrench"></i>

                        <strong>
                            {{ $simulation->version->service->name }}
                        </strong>
                    </span>

                    <span class="sr-dot"></span>

                    <span>
                        v{{ $simulation->version->version }}
                        · {{ $simulation->version->status }}
                    </span>

                    <span class="sr-dot"></span>

                    <span>
                        <i class="ph-duotone ph-user-gear"></i>

                        {{
                            $simulation->provider?->name
                            ?? 'sem prestador'
                        }}
                    </span>
                </div>
            </div>
        </div>

        <div class="sr-head-actions">
            <a
                class="sr-action blue"
                href="{{ route(
                    'services.simulations.index',
                    [
                        $tenantSlug,
                        'version' => $simulation->service_version_id,
                    ]
                ) }}"
            >
                <i class="ph-duotone ph-plus-circle"></i>
                <span>Nova simulação</span>
            </a>

            <button
                class="sr-action danger icon-only"
                type="button"
                id="open-delete-simulation"
                title="Excluir simulação"
                aria-label="Excluir simulação"
            >
                <i class="ph-duotone ph-trash"></i>
            </button>
        </div>
    </header>

    <section class="sr-state {{ $statusMeta['class'] }}">
        <span
            class="sr-state-icon"
            aria-hidden="true"
        >
            <i class="ph-duotone {{ $statusMeta['icon'] }}"></i>
        </span>

        <div class="sr-state-copy">
            <strong>{{ $statusMeta['label'] }}</strong>

            <span>
                {{ $statusMeta['description'] }}
            </span>
        </div>

        <span class="sr-state-badge">
            <i class="ph-duotone ph-shield-check"></i>
            Ambiente descartável
        </span>
    </section>

    @if(!$isSuccess)
        <section class="sr-panel">
            <header class="sr-panel-head">
                <div class="sr-panel-title">
                    <span
                        class="sr-panel-title-icon red"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-warning-circle"></i>
                    </span>

                    <span class="sr-panel-title-copy">
                        <strong>Problemas encontrados</strong>

                        <span>
                            Corrija a configuração da versão antes de executar novamente.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sr-panel-body">
                @if($errors->isNotEmpty())
                    <div class="sr-error-list">
                        @foreach($errors as $error)
                            <div class="sr-error-item">
                                <i class="ph-duotone ph-x-circle"></i>
                                <span>{{ $error }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="sr-empty">
                        O motor marcou a simulação como inválida, mas não retornou mensagens de erro.
                    </div>
                @endif

                <div class="sr-error-note">
                    <i class="ph-duotone ph-arrow-counter-clockwise"></i>

                    <span>
                        A tentativa temporária foi revertida integralmente.
                        Nenhuma OS, obrigação, pagamento ou movimento financeiro foi persistido.
                    </span>
                </div>
            </div>
        </section>
    @else
        <section class="sr-panel">
            <header class="sr-panel-head">
                <div class="sr-panel-title">
                    <span
                        class="sr-panel-title-icon green"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-chart-line-up"></i>
                    </span>

                    <span class="sr-panel-title-copy">
                        <strong>Resumo financeiro previsto</strong>

                        <span>
                            Resultado calculado para este cenário descartável.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sr-panel-body">
                <div class="sr-summary">
                    <div class="sr-summary-item">
                        <span class="sr-summary-icon">
                            <i class="ph-duotone ph-ruler"></i>
                        </span>

                        <span class="sr-summary-copy">
                            <small>Quantidade operacional</small>

                            <strong>
                                {{
                                    number_format(
                                        (float) ($result['quantity'] ?? 0),
                                        4,
                                        ',',
                                        '.'
                                    )
                                }}
                                {{ $result['unit'] ?? '' }}
                            </strong>
                        </span>
                    </div>

                    <div class="sr-summary-item receivable">
                        <span class="sr-summary-icon">
                            <i class="ph-duotone ph-arrow-circle-down"></i>
                        </span>

                        <span class="sr-summary-copy">
                            <small>Organização recebe</small>

                            <strong>
                                R$ {{
                                    number_format(
                                        (float) ($result['receivable_total'] ?? 0),
                                        2,
                                        ',',
                                        '.'
                                    )
                                }}
                            </strong>
                        </span>
                    </div>

                    <div class="sr-summary-item payable">
                        <span class="sr-summary-icon">
                            <i class="ph-duotone ph-arrow-circle-up"></i>
                        </span>

                        <span class="sr-summary-copy">
                            <small>Prestador recebe</small>

                            <strong>
                                R$ {{
                                    number_format(
                                        (float) ($result['payable_total'] ?? 0),
                                        2,
                                        ',',
                                        '.'
                                    )
                                }}
                            </strong>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        @foreach([
            'receivable' => [
                'label' => 'Composição da cobrança',
                'description' => 'Linhas que formariam o valor a receber pela organização.',
                'icon' => 'ph-arrow-circle-down',
                'class' => 'green',
            ],
            'payable' => [
                'label' => 'Composição da remuneração',
                'description' => 'Linhas que formariam o valor a pagar ao prestador.',
                'icon' => 'ph-arrow-circle-up',
                'class' => '',
            ],
        ] as $direction => $meta)
            @php
                $lines =
                    $direction === 'receivable'
                        ? $receivableLines
                        : $payableLines;
            @endphp

            <section class="sr-panel">
                <header class="sr-panel-head">
                    <div class="sr-panel-title">
                        <span
                            class="
                                sr-panel-title-icon
                                {{ $meta['class'] }}
                            "
                            aria-hidden="true"
                        >
                            <i class="ph-duotone {{ $meta['icon'] }}"></i>
                        </span>

                        <span class="sr-panel-title-copy">
                            <strong>{{ $meta['label'] }}</strong>

                            <span>
                                {{ $meta['description'] }}
                            </span>
                        </span>
                    </div>
                </header>

                <div class="sr-desktop-lines">
                    @if($lines->isEmpty())
                        <div class="sr-empty">
                            Esta versão não gera valores neste lado.
                        </div>
                    @else
                        <div class="sr-table-wrap">
                            <table class="sr-table">
                                <thead>
                                    <tr>
                                        <th>Descrição</th>
                                        <th>Origem</th>
                                        <th>Quantidade</th>
                                        <th>Valor unitário</th>
                                        <th>Efeito</th>
                                        <th>Total</th>
                                        <th>Fórmula</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    @foreach($lines as $line)
                                        @php
                                            $effect =
                                                ($line['financial_effect'] ?? 'add')
                                                    === 'subtract'
                                                    ? 'subtract'
                                                    : 'add';
                                        @endphp

                                        <tr>
                                            <td>
                                                <div class="sr-main">
                                                    <strong>
                                                        {{ $line['description'] }}
                                                    </strong>
                                                </div>
                                            </td>

                                            <td>
                                                {{
                                                    $line['source_type']
                                                    ?? '—'
                                                }}
                                            </td>

                                            <td>
                                                {{
                                                    number_format(
                                                        (float) ($line['quantity'] ?? 0),
                                                        4,
                                                        ',',
                                                        '.'
                                                    )
                                                }}
                                                {{ $line['unit'] ?? '' }}
                                            </td>

                                            <td>
                                                R$ {{
                                                    number_format(
                                                        (float) ($line['unit_price'] ?? 0),
                                                        2,
                                                        ',',
                                                        '.'
                                                    )
                                                }}
                                            </td>

                                            <td>
                                                <span
                                                    class="
                                                        sr-effect
                                                        {{
                                                            $effect === 'subtract'
                                                                ? 'subtract'
                                                                : ''
                                                        }}
                                                    "
                                                >
                                                    <i
                                                        class="
                                                            ph-duotone
                                                            {{
                                                                $effect === 'subtract'
                                                                    ? 'ph-minus-circle'
                                                                    : 'ph-plus-circle'
                                                            }}
                                                        "
                                                    ></i>

                                                    {{
                                                        $effect === 'subtract'
                                                            ? 'Desconto'
                                                            : 'Acréscimo'
                                                    }}
                                                </span>
                                            </td>

                                            <td>
                                                <span class="sr-money">
                                                    R$ {{
                                                        number_format(
                                                            (float) ($line['amount'] ?? 0),
                                                            2,
                                                            ',',
                                                            '.'
                                                        )
                                                    }}
                                                </span>
                                            </td>

                                            <td>
                                                <div
                                                    class="sr-formula"
                                                    title="{{
                                                        data_get(
                                                            $line,
                                                            'rule_snapshot.formula',
                                                            '—'
                                                        )
                                                    }}"
                                                >
                                                    {{
                                                        data_get(
                                                            $line,
                                                            'rule_snapshot.formula',
                                                            '—'
                                                        )
                                                    }}
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="sr-mobile-lines">
                    @forelse($lines as $line)
                        @php
                            $effect =
                                ($line['financial_effect'] ?? 'add')
                                    === 'subtract'
                                    ? 'subtract'
                                    : 'add';
                        @endphp

                        <article class="sr-mobile-line">
                            <div class="sr-mobile-line-head">
                                <div class="sr-main">
                                    <strong>
                                        {{ $line['description'] }}
                                    </strong>

                                    <small>
                                        {{
                                            $line['source_type']
                                            ?? 'Origem não informada'
                                        }}
                                    </small>
                                </div>

                                <span
                                    class="
                                        sr-effect
                                        {{
                                            $effect === 'subtract'
                                                ? 'subtract'
                                                : ''
                                        }}
                                    "
                                >
                                    <i
                                        class="
                                            ph-duotone
                                            {{
                                                $effect === 'subtract'
                                                    ? 'ph-minus-circle'
                                                    : 'ph-plus-circle'
                                            }}
                                        "
                                    ></i>

                                    {{
                                        $effect === 'subtract'
                                            ? 'Desconto'
                                            : 'Acréscimo'
                                    }}
                                </span>
                            </div>

                            <div class="sr-mobile-line-facts">
                                <div class="sr-mobile-line-fact">
                                    <small>Quantidade</small>

                                    <strong>
                                        {{
                                            number_format(
                                                (float) ($line['quantity'] ?? 0),
                                                4,
                                                ',',
                                                '.'
                                            )
                                        }}
                                        {{ $line['unit'] ?? '' }}
                                    </strong>
                                </div>

                                <div class="sr-mobile-line-fact">
                                    <small>Unitário</small>

                                    <strong>
                                        R$ {{
                                            number_format(
                                                (float) ($line['unit_price'] ?? 0),
                                                2,
                                                ',',
                                                '.'
                                            )
                                        }}
                                    </strong>
                                </div>

                                <div class="sr-mobile-line-fact">
                                    <small>Total</small>

                                    <strong>
                                        R$ {{
                                            number_format(
                                                (float) ($line['amount'] ?? 0),
                                                2,
                                                ',',
                                                '.'
                                            )
                                        }}
                                    </strong>
                                </div>
                            </div>

                            @if(
                                filled(
                                    data_get(
                                        $line,
                                        'rule_snapshot.formula'
                                    )
                                )
                            )
                                <div class="sr-mobile-formula">
                                    {{
                                        data_get(
                                            $line,
                                            'rule_snapshot.formula'
                                        )
                                    }}
                                </div>
                            @endif
                        </article>
                    @empty
                        <div class="sr-empty">
                            Esta versão não gera valores neste lado.
                        </div>
                    @endforelse
                </div>
            </section>
        @endforeach

        <section class="sr-panel">
            <header class="sr-panel-head">
                <div class="sr-panel-title">
                    <span
                        class="sr-panel-title-icon green"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-wallet"></i>
                    </span>

                    <span class="sr-panel-title-copy">
                        <strong>Obrigações previstas</strong>

                        <span>
                            Lançamentos financeiros que seriam gerados por este cenário.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sr-panel-body">
                @if($expectedObligations->isEmpty())
                    <div class="sr-empty">
                        Nenhuma obrigação seria gerada.
                    </div>
                @else
                    <div class="sr-obligations">
                        @foreach($expectedObligations as $obligation)
                            <div class="sr-obligation">
                                <span class="sr-obligation-icon">
                                    <i class="ph-duotone ph-receipt"></i>
                                </span>

                                <span class="sr-obligation-copy">
                                    <strong>
                                        {{ $obligation['label'] }}
                                    </strong>

                                    <small>
                                        Obrigação prevista pela simulação
                                    </small>
                                </span>

                                <span class="sr-money">
                                    R$ {{
                                        number_format(
                                            (float) $obligation['amount'],
                                            2,
                                            ',',
                                            '.'
                                        )
                                    }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    <section class="sr-panel">
        <header class="sr-panel-head">
            <div class="sr-panel-title">
                <span
                    class="sr-panel-title-icon violet"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-code"></i>
                </span>

                <span class="sr-panel-title-copy">
                    <strong>Dados injetados</strong>

                    <span>
                        Valores efetivamente enviados ao motor nesta simulação.
                    </span>
                </span>
            </div>
        </header>

        <div class="sr-panel-body">
            @if($simulationValues->isEmpty())
                <div class="sr-empty">
                    Nenhum valor foi injetado.
                </div>
            @else
                <div class="sr-table-wrap">
                    <table class="sr-table compact">
                        <thead>
                            <tr>
                                <th>Campo</th>
                                <th>Valor</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($simulationValues as $key => $value)
                                @php
                                    $field =
                                        $simulation
                                            ->version
                                            ->fields
                                            ->firstWhere(
                                                'key',
                                                $key
                                            );
                                @endphp

                                <tr>
                                    <td>
                                        <div class="sr-main">
                                            <strong>
                                                {{
                                                    $field?->label
                                                    ?? \Illuminate\Support\Str::headline(
                                                        $key
                                                    )
                                                }}
                                            </strong>

                                            <small>{{ $key }}</small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="sr-value">
                                            {{
                                                is_array($value)
                                                    ? json_encode(
                                                        $value,
                                                        JSON_UNESCAPED_UNICODE
                                                    )
                                                    : $value
                                            }}
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    @if($requiredEvidence->isNotEmpty())
        <section class="sr-panel">
            <header class="sr-panel-head">
                <div class="sr-panel-title">
                    <span
                        class="sr-panel-title-icon violet"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-camera"></i>
                    </span>

                    <span class="sr-panel-title-copy">
                        <strong>Evidências exigidas</strong>

                        <span>
                            Requisitos que seriam aplicados na execução real.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sr-panel-body">
                <div class="sr-evidence-list">
                    @foreach($requiredEvidence as $evidence)
                        <div class="sr-evidence">
                            <span class="sr-evidence-icon">
                                <i class="ph-duotone ph-paperclip"></i>
                            </span>

                            <span class="sr-evidence-copy">
                                <strong>
                                    {{ $evidence['label'] }}
                                </strong>

                                <small>
                                    Etapa:
                                    {{
                                        \Illuminate\Support\Str::headline(
                                            $evidence['phase']
                                            ?? 'execution'
                                        )
                                    }}

                                    @if($evidence['conditional'] ?? false)
                                        · exigida quando a regra financeira produzir valor
                                    @endif
                                </small>
                            </span>
                        </div>
                    @endforeach
                </div>

                <div class="sr-evidence-note">
                    <i class="ph-duotone ph-info"></i>

                    <span>
                        O simulador valida a configuração da exigência,
                        mas não armazena arquivos de teste.
                    </span>
                </div>
            </div>
        </section>
    @endif
</main>

<form
    id="delete-simulation-form"
    method="post"
    action="{{ route(
        'services.simulations.destroy',
        [
            $tenantSlug,
            $simulation,
        ]
    ) }}"
    hidden
>
    @csrf
    @method('delete')
</form>

<dialog
    class="sr-dialog"
    id="delete-simulation-dialog"
    aria-label="Excluir simulação"
>
    <header class="sr-dialog-head">
        <span
            class="sr-dialog-icon"
            aria-hidden="true"
        >
            <i class="ph-duotone ph-trash"></i>
        </span>

        <div>
            <strong>Excluir esta simulação?</strong>
            <small>Somente o cenário descartável será removido.</small>
        </div>
    </header>

    <div class="sr-dialog-body">
        A simulação
        <strong>{{ $simulation->name }}</strong>
        será excluída. Nenhum lançamento real será afetado.
    </div>

    <footer class="sr-dialog-actions">
        <button
            class="sr-action"
            type="button"
            id="cancel-delete-simulation"
        >
            Cancelar
        </button>

        <button
            class="sr-action danger"
            type="button"
            id="confirm-delete-simulation"
        >
            <i class="ph-duotone ph-trash"></i>
            <span>Excluir</span>
        </button>
    </footer>
</dialog>

<script>
document.addEventListener(
    'DOMContentLoaded',
    () => {
        const dialog =
            document.getElementById(
                'delete-simulation-dialog'
            );

        const openButton =
            document.getElementById(
                'open-delete-simulation'
            );

        const cancelButton =
            document.getElementById(
                'cancel-delete-simulation'
            );

        const confirmButton =
            document.getElementById(
                'confirm-delete-simulation'
            );

        const deleteForm =
            document.getElementById(
                'delete-simulation-form'
            );

        const closeDialog = () => {
            if (!dialog) {
                return;
            }

            if (
                typeof dialog.close
                    === 'function'
                && dialog.open
            ) {
                dialog.close();
            } else {
                dialog.removeAttribute(
                    'open'
                );
            }
        };

        const requestCloseDialog = () => {
            if (
                history.state
                    ?.simulationDeleteDialog
            ) {
                history.back();
                return;
            }

            closeDialog();
        };

        const openDialog = () => {
            if (!dialog) {
                return;
            }

            if (
                typeof dialog.showModal
                    === 'function'
            ) {
                dialog.showModal();
            } else {
                dialog.setAttribute(
                    'open',
                    ''
                );
            }

            history.pushState(
                {
                    ...(history.state || {}),
                    simulationDeleteDialog:
                        true,
                },
                '',
                window.location.href
            );
        };

        openButton?.addEventListener(
            'click',
            openDialog
        );

        cancelButton?.addEventListener(
            'click',
            requestCloseDialog
        );

        dialog?.addEventListener(
            'cancel',
            event => {
                event.preventDefault();
                requestCloseDialog();
            }
        );

        confirmButton?.addEventListener(
            'click',
            () => {
                deleteForm?.requestSubmit();
            }
        );

        window.addEventListener(
            'popstate',
            () => {
                if (
                    dialog?.open
                    && !history.state
                        ?.simulationDeleteDialog
                ) {
                    closeDialog();
                }
            }
        );
    }
);
</script>
</div>
@endsection