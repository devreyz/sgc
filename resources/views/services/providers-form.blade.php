@extends('layouts.campo')

@section('title', $provider->exists ? 'Editar prestador' : 'Novo prestador')
@section('page-title', $provider->exists ? 'Editar prestador' : 'Novo prestador')
@section('user-role', 'Gestão de serviços')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'providers',
        $tenantSlug
    );

    $selected = collect(
        old(
            'services',
            $selectedServices
        )
    )
        ->map(fn ($id) => (int) $id)
        ->all();

    $roles =
        \App\Models\ServiceProvider::getAvailableRoles();

    $selectedRoles = old(
        'provider_roles',
        $provider->provider_roles ?? []
    );

    $isEditing = $provider->exists;

    $pageTitle = $isEditing
        ? $provider->name
        : 'Novo prestador';

    $selectedServicesCount =
        count($selected);
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="provider-form-page">
    <header class="pf-head">
        <div class="pf-head-main">
            <span
                class="pf-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-user-gear"></i>
            </span>

            <div class="pf-head-copy">
                <small>
                    {{
                        $isEditing
                            ? 'Editar prestador'
                            : 'Novo prestador'
                    }}
                </small>

                <h1>{{ $pageTitle }}</h1>

                <div class="pf-head-meta">
                    <span>
                        <i class="ph-duotone ph-briefcase"></i>

                        Gestão de serviços
                    </span>

                    @if($isEditing)
                        <span>·</span>

                        <span>
                            <i
                                class="
                                    ph-duotone
                                    {{
                                        $provider->status
                                            ? 'ph-check-circle'
                                            : 'ph-pause-circle'
                                    }}
                                "
                            ></i>

                            <strong>
                                {{
                                    $provider->status
                                        ? 'Ativo'
                                        : 'Inativo'
                                }}
                            </strong>
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <a
            class="pf-action"
            href="{{ route(
                'services.providers.index',
                $tenantSlug
            ) }}"
        >
            <i class="ph-duotone ph-arrow-left"></i>
            <span>Voltar</span>
        </a>
    </header>

    <div
        id="provider-feedback"
        class="pf-feedback"
        role="alert"
    ></div>

    <form
        id="provider-form"
        method="post"
        action="{{
            $provider->exists
                ? route(
                    'services.providers.update',
                    [
                        $tenantSlug,
                        $provider,
                    ]
                )
                : route(
                    'services.providers.store',
                    $tenantSlug
                )
        }}"
    >
        @csrf

        @if($provider->exists)
            @method('PUT')
        @endif

        <section class="pf-workspace">
            <nav
                class="pf-tabs"
                aria-label="Seções do cadastro"
            >
                <button
                    class="pf-tab active"
                    type="button"
                    data-tab="profile"
                >
                    <i class="ph-duotone ph-identification-card"></i>

                    <span class="pf-tab-copy">
                        <strong>Cadastro</strong>
                        <small>Identificação e endereço</small>
                    </span>
                </button>

                <button
                    class="pf-tab"
                    type="button"
                    data-tab="access"
                >
                    <i class="ph-duotone ph-shield-check"></i>

                    <span class="pf-tab-copy">
                        <strong>Acesso</strong>
                        <small>Usuário e permissões</small>
                    </span>
                </button>

                <button
                    class="pf-tab"
                    type="button"
                    data-tab="services"
                >
                    <i class="ph-duotone ph-wrench"></i>

                    <span class="pf-tab-copy">
                        <strong>Serviços</strong>
                        <small>Habilitações</small>
                    </span>

                    <span
                        class="pf-tab-count"
                        id="services-tab-count"
                    >
                        {{ $selectedServicesCount }}
                    </span>
                </button>

                <button
                    class="pf-tab"
                    type="button"
                    data-tab="payment"
                >
                    <i class="ph-duotone ph-bank"></i>

                    <span class="pf-tab-copy">
                        <strong>Pagamento</strong>
                        <small>Dados bancários e notas</small>
                    </span>
                </button>
            </nav>

            {{-- ==================================================
                 CADASTRO
                 ================================================== --}}

            <section
                class="pf-panel"
                data-panel="profile"
            >
                <header class="pf-panel-head">
                    <div class="pf-panel-title">
                        <span
                            class="pf-panel-title-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-identification-card"></i>
                        </span>

                        <span class="pf-panel-title-copy">
                            <strong>Dados do prestador</strong>

                            <span>
                                Identificação, contato e endereço.
                            </span>
                        </span>
                    </div>
                </header>

                <div class="pf-panel-body">
                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Identificação</strong>

                            <span>
                                Dados principais usados no cadastro e nas ordens.
                            </span>
                        </div>

                        <div class="pf-grid">
                            <label class="pf-field span-2">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-user"></i>
                                    Nome completo
                                </span>

                                <input
                                    class="pf-control"
                                    name="name"
                                    value="{{ old(
                                        'name',
                                        $provider->name
                                    ) }}"
                                    required
                                    maxlength="255"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-briefcase"></i>
                                    Tipo de atuação
                                </span>

                                <select
                                    class="pf-control"
                                    name="type"
                                    required
                                >
                                    @foreach([
                                        'tratorista' => 'Tratorista',
                                        'motorista' => 'Motorista',
                                        'diarista' => 'Diarista',
                                        'tecnico' => 'Técnico',
                                        'consultor' => 'Consultor',
                                        'outro' => 'Outro',
                                    ] as $value => $label)
                                        <option
                                            value="{{ $value }}"
                                            @selected(
                                                old(
                                                    'type',
                                                    $provider->type ?: 'outro'
                                                ) === $value
                                            )
                                        >
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-identification-card"></i>
                                    CPF
                                </span>

                                <input
                                    class="pf-control"
                                    name="cpf"
                                    value="{{ old(
                                        'cpf',
                                        $provider->cpf
                                    ) }}"
                                    maxlength="14"
                                    inputmode="numeric"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-cardholder"></i>
                                    RG
                                </span>

                                <input
                                    class="pf-control"
                                    name="rg"
                                    value="{{ old(
                                        'rg',
                                        $provider->rg
                                    ) }}"
                                    maxlength="20"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-phone"></i>
                                    Telefone
                                </span>

                                <input
                                    class="pf-control"
                                    name="phone"
                                    value="{{ old(
                                        'phone',
                                        $provider->phone
                                    ) }}"
                                    maxlength="20"
                                    inputmode="tel"
                                >
                            </label>

                            <label class="pf-field span-2">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-envelope-simple"></i>
                                    E-mail
                                </span>

                                <input
                                    class="pf-control"
                                    type="email"
                                    name="email"
                                    value="{{ old(
                                        'email',
                                        $provider->email
                                    ) }}"
                                    maxlength="191"
                                >
                            </label>

                            <div class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-toggle-right"></i>
                                    Situação
                                </span>

                                <div class="pf-status-row">
                                    <div class="pf-status-copy">
                                        <strong>Prestador ativo</strong>

                                        <small>
                                            Pode receber novas ordens de serviço.
                                        </small>
                                    </div>

                                    <label class="pf-switch">
                                        <input
                                            type="hidden"
                                            name="status"
                                            value="0"
                                        >

                                        <input
                                            id="provider-status"
                                            type="checkbox"
                                            name="status"
                                            value="1"
                                            @checked(
                                                (bool) old(
                                                    'status',
                                                    $provider->exists
                                                        ? $provider->status
                                                        : true
                                                )
                                            )
                                        >

                                        <span class="pf-switch-track"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Endereço</strong>

                            <span>
                                Informações de localização do prestador.
                            </span>
                        </div>

                        <div class="pf-grid">
                            <label class="pf-field span-2">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-map-pin"></i>
                                    Endereço
                                </span>

                                <input
                                    class="pf-control"
                                    name="address"
                                    value="{{ old(
                                        'address',
                                        $provider->address
                                    ) }}"
                                    maxlength="255"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-buildings"></i>
                                    Cidade
                                </span>

                                <input
                                    class="pf-control"
                                    name="city"
                                    value="{{ old(
                                        'city',
                                        $provider->city
                                    ) }}"
                                    maxlength="100"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-map-trifold"></i>
                                    UF
                                </span>

                                <input
                                    class="pf-control"
                                    name="state"
                                    value="{{ old(
                                        'state',
                                        $provider->state
                                    ) }}"
                                    maxlength="2"
                                    style="text-transform:uppercase"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-mailbox"></i>
                                    CEP
                                </span>

                                <input
                                    class="pf-control"
                                    name="zip_code"
                                    value="{{ old(
                                        'zip_code',
                                        $provider->zip_code
                                    ) }}"
                                    maxlength="10"
                                    inputmode="numeric"
                                >
                            </label>
                        </div>
                    </section>
                </div>
            </section>

            {{-- ==================================================
                 ACESSO
                 ================================================== --}}

            <section
                class="pf-panel"
                data-panel="access"
                hidden
            >
                <header class="pf-panel-head">
                    <div class="pf-panel-title">
                        <span
                            class="pf-panel-title-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-shield-check"></i>
                        </span>

                        <span class="pf-panel-title-copy">
                            <strong>Acesso ao portal</strong>

                            <span>
                                Vínculo com usuário e permissões operacionais.
                            </span>
                        </span>
                    </div>
                </header>

                <div class="pf-panel-body">
                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Usuário da organização</strong>

                            <span>
                                O vínculo é opcional e permite acesso com a própria conta.
                            </span>
                        </div>

                        <div class="pf-grid">
                            <label class="pf-field span-2">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-user-circle"></i>
                                    Usuário vinculado

                                    <span class="pf-label-note">
                                        opcional
                                    </span>
                                </span>

                                <select
                                    class="pf-control"
                                    name="user_id"
                                    @disabled(
                                        $provider->exists
                                        && $provider->user_id
                                    )
                                >
                                    <option value="">
                                        Sem usuário vinculado
                                    </option>

                                    @foreach($users as $user)
                                        <option
                                            value="{{ $user->id }}"
                                            @selected(
                                                (int) old(
                                                    'user_id',
                                                    $provider->user_id
                                                ) === $user->id
                                            )
                                        >
                                            {{ $user->name }}
                                            ·
                                            {{ $user->email }}
                                        </option>
                                    @endforeach
                                </select>

                                @if(
                                    $provider->exists
                                    && $provider->user_id
                                )
                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="{{ $provider->user_id }}"
                                    >

                                    <small class="pf-help">
                                        O usuário vinculado é protegido para preservar histórico e permissões.
                                    </small>
                                @endif
                            </label>
                        </div>
                    </section>

                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Permissões operacionais</strong>

                            <span>
                                Aplicadas apenas quando existe um usuário vinculado.
                                A função geral de prestador é adicionada automaticamente.
                            </span>
                        </div>

                        <div class="pf-option-grid">
                            @foreach($roles as $value => $label)
                                <label class="pf-option">
                                    <input
                                        type="checkbox"
                                        name="provider_roles[]"
                                        value="{{ $value }}"
                                        @checked(
                                            in_array(
                                                $value,
                                                $selectedRoles,
                                                true
                                            )
                                        )
                                    >

                                    <span class="pf-option-copy">
                                        <strong>{{ $label }}</strong>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </section>
                </div>
            </section>

            {{-- ==================================================
                 SERVIÇOS
                 ================================================== --}}

            <section
                class="pf-panel"
                data-panel="services"
                hidden
            >
                <header class="pf-panel-head">
                    <div class="pf-panel-title">
                        <span
                            class="pf-panel-title-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-wrench"></i>
                        </span>

                        <span class="pf-panel-title-copy">
                            <strong>Serviços habilitados</strong>

                            <span>
                                Atividades que este prestador pode executar.
                            </span>
                        </span>
                    </div>
                </header>

                <div class="pf-panel-body">
                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Habilitações</strong>

                            <span>
                                Valores e fórmulas de remuneração continuam sendo configurados no catálogo.
                            </span>
                        </div>

                        @if($services->isNotEmpty())
                            <div class="pf-services-tools">
                                <div class="pf-search-wrap">
                                    <i class="ph-duotone ph-magnifying-glass"></i>

                                    <input
                                        class="pf-control"
                                        id="service-search"
                                        type="search"
                                        placeholder="Buscar serviço"
                                        autocomplete="off"
                                    >
                                </div>

                                <span
                                    class="pf-selected-count"
                                    id="selected-services-count"
                                >
                                    <i class="ph-duotone ph-check-circle"></i>

                                    <span>
                                        {{ $selectedServicesCount }}
                                        selecionado(s)
                                    </span>
                                </span>
                            </div>

                            <div
                                class="pf-option-grid"
                                id="services-options"
                            >
                                @foreach($services as $service)
                                    <label
                                        class="pf-option"
                                        data-service-option
                                        data-service-search="{{
                                            \Illuminate\Support\Str::lower(
                                                $service->name
                                                .' '
                                                .($service->unit ?: '')
                                            )
                                        }}"
                                    >
                                        <input
                                            type="checkbox"
                                            name="services[]"
                                            value="{{ $service->id }}"
                                            @checked(
                                                in_array(
                                                    $service->id,
                                                    $selected,
                                                    true
                                                )
                                            )
                                        >

                                        <span class="pf-option-copy">
                                            <strong>
                                                {{ $service->name }}
                                            </strong>

                                            <small>
                                                Unidade:
                                                {{
                                                    $service->unit
                                                    ?: 'não informada'
                                                }}
                                            </small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <div
                                class="pf-services-empty-filter"
                                id="services-empty-filter"
                            >
                                Nenhum serviço corresponde à busca.
                            </div>
                        @else
                            <div class="pf-help">
                                Cadastre um serviço no catálogo antes de habilitar prestadores.
                            </div>
                        @endif
                    </section>
                </div>
            </section>

            {{-- ==================================================
                 PAGAMENTO
                 ================================================== --}}

            <section
                class="pf-panel"
                data-panel="payment"
                hidden
            >
                <header class="pf-panel-head">
                    <div class="pf-panel-title">
                        <span
                            class="pf-panel-title-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-bank"></i>
                        </span>

                        <span class="pf-panel-title-copy">
                            <strong>Pagamento e observações</strong>

                            <span>
                                Dados de apoio à tesouraria e informações internas.
                            </span>
                        </span>
                    </div>
                </header>

                <div class="pf-panel-body">
                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Dados bancários</strong>

                            <span>
                                Estes dados facilitam o pagamento, mas não definem o valor da remuneração.
                            </span>
                        </div>

                        <div class="pf-grid">
                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-bank"></i>
                                    Banco
                                </span>

                                <input
                                    class="pf-control"
                                    name="bank_name"
                                    value="{{ old(
                                        'bank_name',
                                        $provider->bank_name
                                    ) }}"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-hash"></i>
                                    Agência
                                </span>

                                <input
                                    class="pf-control"
                                    name="bank_agency"
                                    value="{{ old(
                                        'bank_agency',
                                        $provider->bank_agency
                                    ) }}"
                                >
                            </label>

                            <label class="pf-field">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-credit-card"></i>
                                    Conta
                                </span>

                                <input
                                    class="pf-control"
                                    name="bank_account"
                                    value="{{ old(
                                        'bank_account',
                                        $provider->bank_account
                                    ) }}"
                                >
                            </label>

                            <label class="pf-field span-2">
                                <span class="pf-label">
                                    <i class="ph-duotone ph-pix-logo"></i>
                                    Chave PIX
                                </span>

                                <input
                                    class="pf-control"
                                    name="pix_key"
                                    value="{{ old(
                                        'pix_key',
                                        $provider->pix_key
                                    ) }}"
                                >
                            </label>
                        </div>
                    </section>

                    <section class="pf-section">
                        <div class="pf-section-title">
                            <strong>Observações</strong>

                            <span>
                                Informações internas úteis para a gestão.
                            </span>
                        </div>

                        <label class="pf-field full">
                            <span class="pf-label">
                                <i class="ph-duotone ph-note"></i>
                                Observações
                            </span>

                            <textarea
                                class="pf-control"
                                name="notes"
                                rows="4"
                            >{{ old(
                                'notes',
                                $provider->notes
                            ) }}</textarea>
                        </label>
                    </section>
                </div>
            </section>
        </section>

        <footer class="pf-form-actions">
            <a
                class="pf-action"
                href="{{ route(
                    'services.providers.index',
                    $tenantSlug
                ) }}"
            >
                <i class="ph-duotone ph-x"></i>
                <span>Cancelar</span>
            </a>

            <button
                class="pf-action primary"
                type="submit"
                id="provider-submit"
            >
                <i class="ph-duotone ph-floppy-disk"></i>

                <span>
                    {{
                        $isEditing
                            ? 'Salvar alterações'
                            : 'Salvar prestador'
                    }}
                </span>
            </button>
        </footer>
    </form>
</main>

<script>
document.addEventListener(
    'DOMContentLoaded',
    () => {
        const form =
            document.getElementById(
                'provider-form'
            );

        if (!form) {
            return;
        }

        const tabs = [
            ...document.querySelectorAll(
                '[data-tab]'
            ),
        ];

        const panels = [
            ...document.querySelectorAll(
                '[data-panel]'
            ),
        ];

        const feedback =
            document.getElementById(
                'provider-feedback'
            );

        const submitButton =
            document.getElementById(
                'provider-submit'
            );

        const tabNames =
            new Set(
                panels.map(
                    panel =>
                        panel.dataset.panel
                )
            );

        const showTab = (
            name,
            {
                updateHash = true,
            } = {}
        ) => {
            const target =
                tabNames.has(name)
                    ? name
                    : 'profile';

            tabs.forEach(tab => {
                const active =
                    tab.dataset.tab
                    === target;

                tab.classList.toggle(
                    'active',
                    active
                );

                tab.setAttribute(
                    'aria-selected',
                    active
                        ? 'true'
                        : 'false'
                );

                if (active) {
                    tab.scrollIntoView({
                        behavior: 'smooth',
                        inline: 'center',
                        block: 'nearest',
                    });
                }
            });

            panels.forEach(panel => {
                panel.hidden =
                    panel.dataset.panel
                    !== target;
            });

            if (
                updateHash
                && window.location.hash
                    !== `#${target}`
            ) {
                history.replaceState(
                    history.state,
                    '',
                    `#${target}`
                );
            }
        };

        tabs.forEach(tab => {
            tab.addEventListener(
                'click',
                () => {
                    showTab(
                        tab.dataset.tab
                    );
                }
            );
        });

        window.addEventListener(
            'hashchange',
            () => {
                showTab(
                    window.location.hash
                        .replace('#', ''),
                    {
                        updateHash: false,
                    }
                );
            }
        );

        showTab(
            window.location.hash
                .replace('#', '')
                || 'profile',
            {
                updateHash: false,
            }
        );

        const revealFieldTab =
            field => {
                const panel =
                    field?.closest(
                        '[data-panel]'
                    );

                if (!panel) {
                    return;
                }

                showTab(
                    panel.dataset.panel
                );
            };

        form.addEventListener(
            'invalid',
            event => {
                revealFieldTab(
                    event.target
                );

                const panel =
                    event.target.closest(
                        '[data-panel]'
                    );

                if (panel) {
                    const tab =
                        tabs.find(
                            item =>
                                item.dataset.tab
                                === panel.dataset.panel
                        );

                    tab?.classList.add(
                        'has-error'
                    );
                }
            },
            true
        );

        const serviceSearch =
            document.getElementById(
                'service-search'
            );

        const serviceOptions = [
            ...document.querySelectorAll(
                '[data-service-option]'
            ),
        ];

        const emptyFilter =
            document.getElementById(
                'services-empty-filter'
            );

        const servicesCount =
            document.getElementById(
                'selected-services-count'
            );

        const servicesTabCount =
            document.getElementById(
                'services-tab-count'
            );

        const serviceCheckboxes = [
            ...form.querySelectorAll(
                'input[name="services[]"]'
            ),
        ];

        const normalizeText = value =>
            String(value || '')
                .toLocaleLowerCase(
                    'pt-BR'
                )
                .normalize('NFD')
                .replace(
                    /[\u0300-\u036f]/g,
                    ''
                )
                .trim();

        const updateServicesCount = () => {
            const count =
                serviceCheckboxes.filter(
                    field => field.checked
                ).length;

            if (servicesCount) {
                const label =
                    servicesCount.querySelector(
                        'span'
                    );

                if (label) {
                    label.textContent =
                        `${count} selecionado(s)`;
                }
            }

            if (servicesTabCount) {
                servicesTabCount.textContent =
                    String(count);
            }
        };

        const filterServices = () => {
            const query =
                normalizeText(
                    serviceSearch?.value
                );

            let visible = 0;

            serviceOptions.forEach(option => {
                const haystack =
                    normalizeText(
                        option.dataset
                            .serviceSearch
                    );

                const show =
                    !query
                    || haystack.includes(
                        query
                    );

                option.hidden =
                    !show;

                if (show) {
                    visible += 1;
                }
            });

            emptyFilter?.classList.toggle(
                'show',
                visible === 0
            );
        };

        serviceSearch?.addEventListener(
            'input',
            filterServices
        );

        serviceCheckboxes.forEach(
            field => {
                field.addEventListener(
                    'change',
                    updateServicesCount
                );
            }
        );

        updateServicesCount();

        form.addEventListener(
            'submit',
            async event => {
                event.preventDefault();

                tabs.forEach(
                    tab =>
                        tab.classList.remove(
                            'has-error'
                        )
                );

                if (!form.checkValidity()) {
                    const invalid =
                        form.querySelector(
                            ':invalid'
                        );

                    revealFieldTab(
                        invalid
                    );

                    window.requestAnimationFrame(
                        () => {
                            invalid?.reportValidity();
                            invalid?.focus({
                                preventScroll: true,
                            });

                            invalid?.scrollIntoView({
                                behavior: 'smooth',
                                block: 'center',
                            });
                        }
                    );

                    return;
                }

                if (!submitButton) {
                    return;
                }

                submitButton.disabled =
                    true;

                const originalText =
                    submitButton
                        .querySelector(
                            'span'
                        )
                        ?.textContent;

                const buttonText =
                    submitButton.querySelector(
                        'span'
                    );

                if (buttonText) {
                    buttonText.textContent =
                        'Salvando…';
                }

                if (feedback) {
                    feedback.className =
                        'pf-feedback';

                    feedback.textContent =
                        '';
                }

                try {
                    const response =
                        await fetch(
                            form.action,
                            {
                                method: 'POST',
                                body:
                                    new FormData(
                                        form
                                    ),
                                headers: {
                                    'Accept':
                                        'application/json',
                                    'X-Requested-With':
                                        'XMLHttpRequest',
                                },
                            }
                        );

                    const payload =
                        await response
                            .json()
                            .catch(
                                () => ({})
                            );

                    if (!response.ok) {
                        const errors =
                            Object.values(
                                payload.errors
                                || {}
                            ).flat();

                        throw {
                            validation:
                                payload.errors
                                || {},
                            message:
                                errors.length
                                    ? errors.join(
                                        '\n'
                                    )
                                    : (
                                        payload.message
                                        || 'Não foi possível salvar o prestador.'
                                    ),
                        };
                    }

                    if (feedback) {
                        feedback.className =
                            'pf-feedback show ok';

                        feedback.innerHTML = '';

                        const icon =
                            document.createElement(
                                'i'
                            );

                        icon.className =
                            'ph-duotone ph-check-circle';

                        const text =
                            document.createElement(
                                'span'
                            );

                        text.textContent =
                            payload.message
                            || 'Prestador salvo com sucesso.';

                        feedback.append(
                            icon,
                            text
                        );
                    }

                    if (
                        payload.url
                        && payload.url
                            !== window.location.href
                    ) {
                        window.location.assign(
                            payload.url
                        );

                        return;
                    }
                } catch (error) {
                    const validation =
                        error?.validation
                        || {};

                    const firstFieldName =
                        Object.keys(
                            validation
                        )[0];

                    if (firstFieldName) {
                        const baseName =
                            firstFieldName
                                .replace(
                                    /\.\d+.*$/,
                                    '[]'
                                );

                        const field =
                            form.querySelector(
                                `[name="${CSS.escape(firstFieldName)}"], [name="${CSS.escape(baseName)}"]`
                            );

                        revealFieldTab(
                            field
                        );
                    }

                    if (feedback) {
                        feedback.className =
                            'pf-feedback show error';

                        feedback.innerHTML =
                            '';

                        const icon =
                            document.createElement(
                                'i'
                            );

                        icon.className =
                            'ph-duotone ph-warning-circle';

                        const content =
                            document.createElement(
                                'div'
                            );

                        const strong =
                            document.createElement(
                                'strong'
                            );

                        strong.textContent =
                            'Revise os dados:';

                        const ul =
                            document.createElement(
                                'ul'
                            );

                        ul.className =
                            'pf-errors';

                        String(
                            error?.message
                            || 'Não foi possível salvar o prestador.'
                        )
                            .split('\n')
                            .filter(Boolean)
                            .forEach(message => {
                                const li =
                                    document.createElement(
                                        'li'
                                    );

                                li.textContent =
                                    message;

                                ul.appendChild(
                                    li
                                );
                            });

                        content.append(
                            strong,
                            ul
                        );

                        feedback.append(
                            icon,
                            content
                        );

                        feedback.scrollIntoView({
                            behavior: 'smooth',
                            block: 'center',
                        });
                    }
                } finally {
                    submitButton.disabled =
                        false;

                    if (buttonText) {
                        buttonText.textContent =
                            originalText
                            || 'Salvar prestador';
                    }
                }
            }
        );
    }
);
</script>
</div>
@endsection
