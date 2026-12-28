@extends('layouts.campo')

@section('title', 'Simulador de serviços')
@section('page-title', 'Laboratório de serviços')
@section('page-subtitle', 'Teste versões, medições, preços e obrigações sem criar lançamentos reais.')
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

    $simulationsOnPage = method_exists($simulations, 'count')
        ? $simulations->count()
        : count($simulations);

    $currentPage = method_exists($simulations, 'currentPage')
        ? $simulations->currentPage()
        : 1;

    $lastPage = method_exists($simulations, 'lastPage')
        ? $simulations->lastPage()
        : 1;
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="sim-workspace">
    <header class="sim-head">
        <div class="sim-head-main">
            <span
                class="sim-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-flask"></i>
            </span>

            <div class="sim-head-copy">
                <small>Laboratório de serviços</small>

                <h1>Simulador</h1>

                <div class="sim-head-meta">
                    <span>
                        <i class="ph-duotone ph-database"></i>
                        Transação descartável
                    </span>

                    <span class="sim-dot"></span>

                    <span>
                        <i class="ph-duotone ph-files"></i>

                        <strong>{{ $simulationsOnPage }}</strong>
                        nesta página
                    </span>
                </div>
            </div>
        </div>

        <span class="sim-head-state">
            <i class="ph-duotone ph-shield-check"></i>
            Ambiente de teste
        </span>
    </header>

    <section class="sim-safety">
        <span
            class="sim-safety-icon"
            aria-hidden="true"
        >
            <i class="ph-duotone ph-shield-check"></i>
        </span>

        <div class="sim-safety-copy">
            <strong>Simulação segura</strong>

            <span>
                O mesmo validador e motor financeiro das OS reais é executado
                em uma transação descartável. Nenhuma OS, obrigação, despesa,
                pagamento ou movimento bancário oficial é criado.
            </span>
        </div>
    </section>

    <div class="sim-main-grid">
        <section class="sim-panel">
            <header class="sim-panel-head">
                <div class="sim-panel-title">
                    <span
                        class="sim-panel-title-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-test-tube"></i>
                    </span>

                    <span class="sim-panel-title-copy">
                        <strong>Nova simulação</strong>

                        <span>
                            Escolha a versão e altere somente o que deseja testar.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sim-panel-body">
                <form
                    class="sim-form"
                    method="post"
                    action="{{ route(
                        'services.simulations.store',
                        $tenantSlug
                    ) }}"
                >
                    @csrf

                    <section class="sim-section">
                        <div class="sim-section-head">
                            <div class="sim-section-copy">
                                <strong>Cenário</strong>

                                <span>
                                    Identifique o teste e escolha a configuração do serviço.
                                </span>
                            </div>
                        </div>

                        <div class="sim-fields">
                            <label class="sim-field">
                                <span class="sim-label">
                                    <i class="ph-duotone ph-tag"></i>
                                    Nome do cenário
                                </span>

                                <input
                                    class="sim-control"
                                    name="name"
                                    maxlength="191"
                                    value="{{ old('name') }}"
                                    placeholder="Ex.: 20 horas com desconto de óleo"
                                >
                            </label>

                            <label class="sim-field">
                                <span class="sim-label">
                                    <i class="ph-duotone ph-stack"></i>
                                    Versão do serviço
                                    <span class="sim-required">*</span>
                                </span>

                                <select
                                    class="sim-control"
                                    id="simulation-version"
                                    name="service_version_id"
                                    required
                                >
                                    <option value="">
                                        Selecione
                                    </option>

                                    @foreach($versions as $version)
                                        <option
                                            value="{{ $version->id }}"
                                            data-payable="{{
                                                $version->payable_enabled
                                                    ? '1'
                                                    : '0'
                                            }}"
                                            @selected(
                                                (string) old(
                                                    'service_version_id',
                                                    request('version')
                                                )
                                                === (string) $version->id
                                            )
                                        >
                                            {{ $version->service->name }}
                                            · v{{ $version->version }}
                                            · {{
                                                $version->status === 'draft'
                                                    ? 'rascunho'
                                                    : (
                                                        $version->status === 'published'
                                                            ? 'publicada'
                                                            : 'encerrada'
                                                    )
                                            }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>

                            <label class="sim-field full">
                                <span class="sim-label">
                                    <i class="ph-duotone ph-user-gear"></i>
                                    Prestador usado no cálculo
                                </span>

                                <select
                                    class="sim-control"
                                    id="simulation-provider"
                                    name="service_provider_id"
                                >
                                    <option value="">
                                        Usar automaticamente um prestador ativo
                                    </option>

                                    @foreach($providers as $provider)
                                        <option
                                            value="{{ $provider->id }}"
                                            @selected(
                                                old('service_provider_id')
                                                    == $provider->id
                                            )
                                        >
                                            {{ $provider->name }}
                                        </option>
                                    @endforeach
                                </select>

                                <small class="sim-help">
                                    Tarifas específicas do prestador selecionado serão consideradas.
                                </small>

                                <span
                                    class="sim-provider-state"
                                    id="provider-payable-state"
                                >
                                    <i class="ph-duotone ph-info"></i>
                                    Esta versão gera remuneração ao prestador.
                                </span>
                            </label>
                        </div>

                        <label class="sim-auto-fill">
                            <input
                                id="auto-fill"
                                type="checkbox"
                                name="auto_fill"
                                value="1"
                                @checked(old('auto_fill', '1'))
                            >

                            <span class="sim-auto-fill-copy">
                                <strong>Injetar dados automaticamente</strong>

                                <small>
                                    Gera valores seguros para os campos e uma diferença
                                    padrão de medidor de 20 unidades. Tudo que você
                                    preencher manualmente substitui o valor automático.
                                </small>
                            </span>
                        </label>
                    </section>

                    @foreach($versions as $version)
                        @php
                            $snapshotFields =
                                collect(
                                    $version->snapshot()['fields']
                                    ?? []
                                );

                            $regularFields =
                                $snapshotFields->reject(
                                    fn ($field) =>
                                        in_array(
                                            $field['type'] ?? null,
                                            [
                                                'image',
                                                'file',
                                                'signature',
                                            ],
                                            true
                                        )
                                );

                            $evidenceFields =
                                $snapshotFields->whereIn(
                                    'type',
                                    [
                                        'image',
                                        'file',
                                        'signature',
                                    ]
                                );
                        @endphp

                        <section
                            class="sim-section sim-version-fields"
                            data-simulation-fields="{{ $version->id }}"
                            hidden
                        >
                            <div class="sim-section-head">
                                <div class="sim-section-copy">
                                    <strong>Dados da execução</strong>

                                    <span>
                                        Preencha apenas os campos que deseja sobrescrever no cenário.
                                    </span>
                                </div>
                            </div>

                            @if($regularFields->isEmpty() && $evidenceFields->isEmpty())
                                <div class="sim-help">
                                    Esta versão não possui campos adicionais configurados.
                                </div>
                            @else
                                <div class="sim-fields">
                                    @foreach($regularFields as $field)
                                        @php
                                            $type =
                                                $field['type']
                                                ?? 'text';

                                            $isFull =
                                                $type === 'textarea';
                                        @endphp

                                        <label
                                            class="
                                                sim-field
                                                {{ $isFull ? 'full' : '' }}
                                            "
                                        >
                                            <span class="sim-label">
                                                {{ $field['label'] }}

                                                @if($field['required'] ?? false)
                                                    <span class="sim-required">*</span>
                                                @endif

                                                @if($field['unit'] ?? null)
                                                    <span class="sim-unit">
                                                        ({{ $field['unit'] }})
                                                    </span>
                                                @endif
                                            </span>

                                            @if($type === 'textarea')
                                                <textarea
                                                    class="sim-control"
                                                    name="values[{{ $field['key'] }}]"
                                                    disabled
                                                    placeholder="Deixe vazio para valor automático"
                                                >{{ old(
                                                    'values.'.$field['key']
                                                ) }}</textarea>
                                            @elseif($type === 'boolean')
                                                <select
                                                    class="sim-control"
                                                    name="values[{{ $field['key'] }}]"
                                                    disabled
                                                >
                                                    <option value="">
                                                        Automático/vazio
                                                    </option>

                                                    <option value="1">
                                                        Sim
                                                    </option>

                                                    <option value="0">
                                                        Não
                                                    </option>
                                                </select>
                                            @elseif($type === 'select')
                                                <select
                                                    class="sim-control"
                                                    name="values[{{ $field['key'] }}]"
                                                    disabled
                                                >
                                                    <option value="">
                                                        Automático/vazio
                                                    </option>

                                                    @foreach(
                                                        ($field['options'] ?? [])
                                                        as $key => $option
                                                    )
                                                        <option
                                                            value="{{
                                                                is_int($key)
                                                                    ? $option
                                                                    : $key
                                                            }}"
                                                        >
                                                            {{ $option }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input
                                                    class="sim-control"
                                                    name="values[{{ $field['key'] }}]"
                                                    disabled
                                                    value="{{ old(
                                                        'values.'.$field['key']
                                                    ) }}"
                                                    type="{{
                                                        in_array(
                                                            $type,
                                                            [
                                                                'integer',
                                                                'decimal',
                                                                'money',
                                                                'quantity',
                                                                'meter',
                                                            ]
                                                        )
                                                            ? 'number'
                                                            : (
                                                                $type === 'date'
                                                                    ? 'date'
                                                                    : (
                                                                        $type === 'datetime'
                                                                            ? 'datetime-local'
                                                                            : 'text'
                                                                    )
                                                            )
                                                    }}"
                                                    @if(
                                                        in_array(
                                                            $type,
                                                            [
                                                                'decimal',
                                                                'money',
                                                                'quantity',
                                                                'meter',
                                                            ]
                                                        )
                                                    )
                                                        step="any"
                                                    @endif
                                                    placeholder="Deixe vazio para valor automático"
                                                >
                                            @endif

                                            <small class="sim-help">
                                                {{
                                                    \Illuminate\Support\Str::headline(
                                                        $field['phase']
                                                        ?? 'execution'
                                                    )
                                                }}
                                                · {{ $field['key'] }}

                                                @if($field['help'] ?? false)
                                                    · {{ $field['help'] }}
                                                @endif
                                            </small>
                                        </label>
                                    @endforeach

                                    @if($evidenceFields->isNotEmpty())
                                        <div class="sim-evidence-list">
                                            <div class="sim-evidence-head">
                                                <i class="ph-duotone ph-paperclip"></i>
                                                Evidências configuradas
                                            </div>

                                            <div class="sim-evidence-items">
                                                @foreach($evidenceFields as $field)
                                                    <div class="sim-evidence-item">
                                                        <i
                                                            class="
                                                                ph-duotone
                                                                {{
                                                                    ($field['type'] ?? null) === 'image'
                                                                        ? 'ph-camera'
                                                                        : (
                                                                            ($field['type'] ?? null) === 'signature'
                                                                                ? 'ph-signature'
                                                                                : 'ph-file'
                                                                        )
                                                                }}
                                                            "
                                                        ></i>

                                                        <span>
                                                            {{ $field['label'] }}
                                                            ·
                                                            {{
                                                                ($field['required'] ?? false)
                                                                    ? 'obrigatória'
                                                                    : 'opcional'
                                                            }}
                                                        </span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </section>
                    @endforeach

                    <div class="sim-form-actions">
                        <button
                            class="sim-action primary"
                            type="submit"
                        >
                            <i class="ph-duotone ph-play"></i>
                            <span>Executar simulação</span>
                        </button>
                    </div>
                </form>
            </div>
        </section>

        <aside class="sim-panel">
            <header class="sim-panel-head">
                <div class="sim-panel-title">
                    <span
                        class="sim-panel-title-icon blue"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-check-square-offset"></i>
                    </span>

                    <span class="sim-panel-title-copy">
                        <strong>O que será conferido</strong>

                        <span>
                            O cenário passa pelas mesmas regras operacionais e financeiras.
                        </span>
                    </span>
                </div>
            </header>

            <div class="sim-panel-body">
                <div class="sim-checks">
                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-list-checks"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Campos e limites</strong>
                            <small>Obrigatoriedade, mínimos e máximos.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-gauge"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Medições</strong>
                            <small>Diferenças e quantidades calculadas.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-arrows-left-right"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Quantidades independentes</strong>
                            <small>Cobrança e remuneração podem usar bases distintas.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-currency-circle-dollar"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Tarifas</strong>
                            <small>Valores padrão e específicos por prestador.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-percent"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Ajustes financeiros</strong>
                            <small>Adicionais, descontos e percentuais.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-wallet"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Obrigações previstas</strong>
                            <small>Contas a receber e valores a pagar.</small>
                        </span>
                    </div>

                    <div class="sim-check-item">
                        <span class="sim-check-icon">
                            <i class="ph-duotone ph-camera"></i>
                        </span>

                        <span class="sim-check-copy">
                            <strong>Evidências</strong>
                            <small>Exigências configuradas para a execução.</small>
                        </span>
                    </div>
                </div>

                <div class="sim-expiration">
                    <i class="ph-duotone ph-clock-countdown"></i>

                    <span>
                        Cenários expiram automaticamente após 30 dias
                        e podem ser excluídos antes disso.
                    </span>
                </div>
            </div>
        </aside>
    </div>

    <section class="sim-panel">
        <header class="sim-panel-head">
            <div class="sim-panel-title">
                <span
                    class="sim-panel-title-icon green"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-history"></i>
                </span>

                <span class="sim-panel-title-copy">
                    <strong>Simulações recentes</strong>

                    <span>
                        Cenários executados neste ambiente de teste.
                    </span>
                </span>
            </div>

            <span class="sim-list-meta">
                {{ $simulationsOnPage }}
                nesta página

                @if($lastPage > 1)
                    · página {{ $currentPage }}
                    de {{ $lastPage }}
                @endif
            </span>
        </header>

        <div class="sim-desktop-list">
            @if($simulationsOnPage === 0)
                <div class="sim-empty">
                    Nenhuma simulação executada.
                </div>
            @else
                <div class="sim-table-wrap">
                    <table
                        class="sim-table"
                        aria-label="Simulações recentes"
                    >
                        <thead>
                            <tr>
                                <th>Cenário</th>
                                <th>Versão</th>
                                <th>Prestador</th>
                                <th>Resultado</th>
                                <th>Criada em</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($simulations as $simulation)
                                <tr>
                                    <td>
                                        <div class="sim-main">
                                            <a
                                                href="{{ route(
                                                    'services.simulations.show',
                                                    [
                                                        $tenantSlug,
                                                        $simulation,
                                                    ]
                                                ) }}"
                                            >
                                                <strong>
                                                    {{ $simulation->name }}
                                                </strong>
                                            </a>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="sim-main">
                                            <strong>
                                                {{
                                                    $simulation
                                                        ->version
                                                        ->service
                                                        ->name
                                                }}
                                            </strong>

                                            <small>
                                                v{{ $simulation->version->version }}
                                                · {{ $simulation->version->status }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        {{
                                            $simulation
                                                ->provider
                                                ?->name
                                            ?? '—'
                                        }}
                                    </td>

                                    <td>
                                        <span
                                            class="
                                                sim-status
                                                {{
                                                    $simulation->status
                                                        === 'success'
                                                        ? 'success'
                                                        : 'error'
                                                }}
                                            "
                                        >
                                            <i
                                                class="
                                                    ph-duotone
                                                    {{
                                                        $simulation->status
                                                            === 'success'
                                                            ? 'ph-check-circle'
                                                            : 'ph-warning-circle'
                                                    }}
                                                "
                                            ></i>

                                            {{
                                                $simulation->status
                                                    === 'success'
                                                    ? 'Funcionou'
                                                    : 'Requer correção'
                                            }}
                                        </span>
                                    </td>

                                    <td>
                                        {{
                                            $simulation
                                                ->created_at
                                                ->format(
                                                    'd/m/Y H:i'
                                                )
                                        }}
                                    </td>

                                    <td>
                                        <button
                                            class="sim-action danger icon-only"
                                            type="button"
                                            data-delete-simulation
                                            data-delete-form="simulation-delete-{{ $simulation->id }}"
                                            data-delete-name="{{ $simulation->name }}"
                                            aria-label="Excluir {{ $simulation->name }}"
                                            title="Excluir simulação"
                                        >
                                            <i class="ph-duotone ph-trash"></i>
                                        </button>

                                        <form
                                            id="simulation-delete-{{ $simulation->id }}"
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
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="sim-mobile-list">
            @forelse($simulations as $simulation)
                <article class="sim-mobile-item">
                    <div class="sim-mobile-top">
                        <div class="sim-main">
                            <strong>
                                {{ $simulation->name }}
                            </strong>

                            <small>
                                {{
                                    $simulation
                                        ->version
                                        ->service
                                        ->name
                                }}
                                · v{{ $simulation->version->version }}
                            </small>
                        </div>

                        <span
                            class="
                                sim-status
                                {{
                                    $simulation->status === 'success'
                                        ? 'success'
                                        : 'error'
                                }}
                            "
                        >
                            <i
                                class="
                                    ph-duotone
                                    {{
                                        $simulation->status === 'success'
                                            ? 'ph-check-circle'
                                            : 'ph-warning-circle'
                                    }}
                                "
                            ></i>

                            {{
                                $simulation->status === 'success'
                                    ? 'Funcionou'
                                    : 'Requer correção'
                            }}
                        </span>
                    </div>

                    <div class="sim-mobile-facts">
                        <div class="sim-mobile-fact">
                            <small>Prestador</small>

                            <strong>
                                {{
                                    $simulation
                                        ->provider
                                        ?->name
                                    ?? 'Automático'
                                }}
                            </strong>
                        </div>

                        <div class="sim-mobile-fact">
                            <small>Criada em</small>

                            <strong>
                                {{
                                    $simulation
                                        ->created_at
                                        ->format(
                                            'd/m/Y H:i'
                                        )
                                }}
                            </strong>
                        </div>
                    </div>

                    <div class="sim-mobile-actions">
                        <a
                            class="sim-action blue"
                            href="{{ route(
                                'services.simulations.show',
                                [
                                    $tenantSlug,
                                    $simulation,
                                ]
                            ) }}"
                        >
                            <i class="ph-duotone ph-eye"></i>
                            <span>Abrir simulação</span>
                        </a>

                        <button
                            class="sim-action danger icon-only"
                            type="button"
                            data-delete-simulation
                            data-delete-form="simulation-delete-mobile-{{ $simulation->id }}"
                            data-delete-name="{{ $simulation->name }}"
                            aria-label="Excluir {{ $simulation->name }}"
                        >
                            <i class="ph-duotone ph-trash"></i>
                        </button>

                        <form
                            id="simulation-delete-mobile-{{ $simulation->id }}"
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
                    </div>
                </article>
            @empty
                <div class="sim-empty">
                    Nenhuma simulação executada.
                </div>
            @endforelse
        </div>

        @if(
            method_exists($simulations, 'hasPages')
            && $simulations->hasPages()
        )
            <div class="sim-pagination">
                {{ $simulations->links() }}
            </div>
        @endif
    </section>
</main>

<dialog
    class="sim-dialog"
    id="delete-simulation-dialog"
    aria-label="Excluir simulação"
>
    <header class="sim-dialog-head">
        <span
            class="sim-dialog-icon"
            aria-hidden="true"
        >
            <i class="ph-duotone ph-trash"></i>
        </span>

        <div>
            <strong>Excluir simulação?</strong>
            <small>Esta ação remove apenas o cenário de teste.</small>
        </div>
    </header>

    <div class="sim-dialog-body">
        <span id="delete-simulation-message">
            A simulação selecionada será excluída.
        </span>
    </div>

    <footer class="sim-dialog-actions">
        <button
            class="sim-action"
            type="button"
            id="cancel-delete-simulation"
        >
            Cancelar
        </button>

        <button
            class="sim-action danger"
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
        const versionSelect =
            document.getElementById(
                'simulation-version'
            );

        const providerState =
            document.getElementById(
                'provider-payable-state'
            );

        const sections = [
            ...document.querySelectorAll(
                '[data-simulation-fields]'
            ),
        ];

        const syncVersion = () => {
            const selectedOption =
                versionSelect
                    ?.selectedOptions
                    ?.[0];

            const versionId =
                versionSelect?.value
                || '';

            sections.forEach(section => {
                const active =
                    section.dataset
                        .simulationFields
                    === versionId;

                section.hidden =
                    !active;

                section
                    .querySelectorAll(
                        'input, select, textarea'
                    )
                    .forEach(input => {
                        input.disabled =
                            !active;
                    });
            });

            const payable =
                selectedOption
                    ?.dataset
                    ?.payable
                === '1';

            providerState
                ?.classList
                .toggle(
                    'show',
                    payable
                );
        };

        versionSelect?.addEventListener(
            'change',
            syncVersion
        );

        syncVersion();

        const dialog =
            document.getElementById(
                'delete-simulation-dialog'
            );

        const message =
            document.getElementById(
                'delete-simulation-message'
            );

        const cancelButton =
            document.getElementById(
                'cancel-delete-simulation'
            );

        const confirmButton =
            document.getElementById(
                'confirm-delete-simulation'
            );

        let pendingDeleteFormId =
            null;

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

            pendingDeleteFormId =
                null;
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

        const openDeleteDialog = button => {
            if (!dialog) {
                return;
            }

            pendingDeleteFormId =
                button.dataset
                    .deleteForm
                || null;

            const name =
                button.dataset
                    .deleteName
                || 'selecionada';

            if (message) {
                message.textContent =
                    `A simulação "${name}" será excluída. Nenhum lançamento real será afetado.`;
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

        document
            .querySelectorAll(
                '[data-delete-simulation]'
            )
            .forEach(button => {
                button.addEventListener(
                    'click',
                    () => {
                        openDeleteDialog(
                            button
                        );
                    }
                );
            });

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
                const form =
                    pendingDeleteFormId
                        ? document.getElementById(
                            pendingDeleteFormId
                        )
                        : null;

                if (!form) {
                    closeDialog();
                    return;
                }

                form.requestSubmit();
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
