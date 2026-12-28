@extends('layouts.campo')

@section('title', 'Nova ordem')
@section('page-title', 'Nova ordem')
@section('user-role', ($managementEntry ?? false) ? 'Gestão de serviços' : (($operator ?? false) ? 'Operação de serviços' : 'Prestador'))

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $managementEntry = (bool) ($managementEntry ?? false);
    $bentoNavigation = \App\Support\PortalNavigation::make(
        $managementEntry ? 'services' : 'provider',
        $managementEntry ? 'new' : 'orders',
        $tenantSlug
    );

    $isOperator = (bool) ($operator ?? false);

    $agendaDate = request()->query('agenda_date');
    $scheduledDefault = now();
    if (is_string($agendaDate) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $agendaDate, $parts)
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        $scheduledDefault->setDate((int) $parts[1], (int) $parts[2], (int) $parts[3]);
    }

    $scheduledValue = old(
        'scheduled_at',
        $managementEntry ? '' : $scheduledDefault->format('Y-m-d\TH:i')
    );

    $scheduledDateValue = substr(
        (string) $scheduledValue,
        0,
        10
    );

    $scheduledTimeValue = substr(
        (string) $scheduledValue,
        11,
        5
    );
@endphp

@section('content')

@once
    <link
        rel="stylesheet"
        href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css"
    >
@endonce


<div class="svc-create">
    <header class="svc-create-head">
        <div class="svc-create-head-main">
            <span
                class="svc-create-head-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-plus-circle"></i>
            </span>

            <div class="svc-create-head-copy">
                <small>Serviços / Ordens</small>
                <h1>Nova ordem de serviço</h1>
                <p>Escolha o serviço, informe os dados e confirme.</p>
            </div>
        </div>

        <div class="svc-create-head-actions">
            @if($managementEntry)
                <a class="svc-back svc-back-accent" href="{{ route('services.management.create', ['tenant' => $tenantSlug, 'batch' => 1]) }}">
                    <i class="ph ph-stack" aria-hidden="true"></i>
                    <span>Lançar em lote</span>
                </a>
            @endif
            <a
                class="svc-back"
                href="{{ route($managementEntry ? 'services.management.index' : 'provider.orders', $tenantSlug) }}"
                aria-label="Voltar às ordens"
            >
                <i class="ph-fill ph-arrow-left"></i>
                <span>Voltar</span>
            </a>
        </div>
    </header>

    @if($errors->any())
        <section class="svc-errors" role="alert">
            <span
                class="svc-errors-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-warning-circle"></i>
            </span>

            <div>
                <strong>Confira os dados</strong>

                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <div class="svc-create-workspace">
        <aside class="svc-workflow-sidebar" aria-label="Etapas da nova ordem">
            <div class="svc-aside-head">
                <strong>Progresso</strong>
                <span id="svc-current-step" aria-live="polite">1 de 4</span>
            </div>
            <div id="svc-order-progress" class="svc-progress-bar" role="progressbar"
                 aria-label="Progresso do cadastro" aria-valuemin="0" aria-valuemax="4" aria-valuenow="1">
                <span id="svc-progress-fill" class="svc-progress-fill"></span>
            </div>
    <nav
        class="svc-steps"
        aria-label="Etapas da ordem"
    >
        <button
            class="svc-step current"
            type="button"
            data-step-button="1"
            aria-current="step"
        >
            <span class="svc-step-icon">
                <i class="ph-fill ph-wrench"></i>
            </span>

            <span class="svc-step-copy">
                <small>1 de 4</small>
                <strong>Serviço</strong>
            </span>
        </button>

        <button
            class="svc-step"
            type="button"
            data-step-button="2"
        >
            <span class="svc-step-icon">
                <i class="ph-fill ph-user-circle"></i>
            </span>

            <span class="svc-step-copy">
                <small>2 de 4</small>
                <strong>Pessoa</strong>
            </span>
        </button>

        <button
            class="svc-step"
            type="button"
            data-step-button="3"
        >
            <span class="svc-step-icon">
                <i class="ph-fill ph-calendar-check"></i>
            </span>

            <span class="svc-step-copy">
                <small>3 de 4</small>
                <strong>Agenda</strong>
            </span>
        </button>

        <button
            class="svc-step"
            type="button"
            data-step-button="4"
        >
            <span class="svc-step-icon">
                <i class="ph-fill ph-check-circle"></i>
            </span>

            <span class="svc-step-copy">
                <small>4 de 4</small>
                <strong>Finalizar</strong>
            </span>
        </button>
    </nav>
            <div class="svc-aside-note">
                <i class="ph-fill ph-info" aria-hidden="true"></i>
                <span>Revise tudo na última etapa antes de criar.</span>
            </div>
        </aside>
        <div class="svc-create-stage">

    <form
        id="service-order-create-form"
        class="svc-form"
        method="post"
        action="{{ route($managementEntry ? 'services.management.store' : 'provider.orders.store', $tenantSlug) }}"
        novalidate
    >
        @csrf

        <section
            class="svc-panel service"
            data-wizard-step="1"
        >
            <header class="svc-panel-head">
                <span
                    class="svc-panel-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-wrench"></i>
                </span>

                <div class="svc-panel-title">
                    <h2>Serviço</h2>
                    <p>Escolha o serviço.</p>
                </div>
            </header>

            <div class="svc-panel-body">
                <div class="svc-fields">
                    @if($isOperator)
                        <label class="svc-field">
                            <span class="svc-label">
                                <i class="ph-fill ph-user-gear"></i>
                                Prestador
                            </span>

                            <select
                                id="service-provider"
                                name="service_provider_id"
                                @required(!$managementEntry)
                                data-custom-select
                                data-native-select
                                data-picker-title="Escolher prestador"
                                data-picker-icon="ph-user-gear"
                                data-picker-tone="violet"
                            >
                                <option value="">Escolher prestador</option>

                                @foreach($providers as $item)
                                    <option
                                        value="{{ $item->id }}"
                                        @if($managementEntry) data-services="{{ implode(',', $item->services->modelKeys()) }}" @endif
                                        data-primary="{{ $item->name }}"
                                        data-search="{{ $item->name }}"
                                        data-option-icon="ph-user-gear"
                                        @selected(old('service_provider_id') == $item->id)
                                    >
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <label class="svc-field">
                        <span class="svc-label">
                            <i class="ph-fill ph-briefcase"></i>
                            Serviço
                        </span>

                        <select
                            id="service-version"
                            name="service_version_id"
                            required
                            data-custom-select
                            data-native-select
                            data-picker-title="Escolher serviço"
                            data-picker-icon="ph-briefcase"
                            data-picker-tone="violet"
                        >
                            <option value="">Escolher serviço</option>

                            @foreach($versions as $version)
                                <option
                                    value="{{ $version->id }}"
                                    data-members-only="{{ $version->members_only ? '1' : '0' }}"
                                    data-service-id="{{ $version->service_id }}"
                                    data-payable="{{ $version->payable_enabled ? '1' : '0' }}"
                                    data-primary="{{ $version->service->name }}"
                                    data-secondary="Versão {{ $version->version }}{{ $version->members_only ? ' · somente membros' : '' }}"
                                    data-search="{{ $version->service->name }} versão {{ $version->version }}"
                                    data-option-icon="ph-wrench"
                                    @selected(old('service_version_id') == $version->id)
                                >
                                    {{ $version->service->name }} — versão {{ $version->version }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>

            <footer class="svc-panel-actions">
                <button
                    class="svc-action primary"
                    type="button"
                    data-next-step
                >
                    Continuar
                    <i class="ph-fill ph-arrow-right"></i>
                </button>
            </footer>
        </section>

        <section
            class="svc-panel person"
            data-wizard-step="2"
            hidden
        >
            <header class="svc-panel-head">
                <span
                    class="svc-panel-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-user-circle"></i>
                </span>

                <div class="svc-panel-title">
                    <h2>Pessoa</h2>
                    <p>Quem receberá o serviço?</p>
                </div>
            </header>

            <div class="svc-panel-body">
                <div class="svc-fields">
                    <label
                        id="member-field"
                        class="svc-field"
                    >
                        <span class="svc-label">
                            <i class="ph-fill ph-users-three"></i>
                            Membro
                            <span
                                id="member-note"
                                class="svc-note"
                            >
                                opcional
                            </span>
                        </span>

                        <select
                            id="associate-select"
                            name="associate_id"
                            data-custom-select
                            data-native-select
                            data-picker-title="Escolher membro"
                            data-picker-icon="ph-users-three"
                            data-picker-tone="green"
                        >
                            <option value="">Beneficiário avulso</option>

                            @foreach($associates as $associate)
                                <option
                                    value="{{ $associate->id }}"
                                    data-name="{{ $associate->nickname ?: $associate->display_name }}"
                                    data-primary="{{ $associate->nickname ?: $associate->display_name }}"
                                    data-secondary="{{ $associate->nickname && $associate->nickname !== $associate->display_name ? $associate->display_name : '' }}"
                                    data-search="{{ $associate->nickname ?: '' }} {{ $associate->display_name }}"
                                    data-option-icon="ph-user-circle"
                                    @selected(old('associate_id') == $associate->id)
                                >
                                    {{ $associate->nickname ?: $associate->display_name }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="svc-field">
                        <span class="svc-label">
                            <i class="ph-fill ph-identification-card"></i>
                            Beneficiário
                        </span>

                        <div class="svc-input person">
                            <span
                                class="svc-input-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-identification-card"></i>
                            </span>

                            <input
                                id="beneficiary-name"
                                name="beneficiary_name"
                                value="{{ old('beneficiary_name') }}"
                                maxlength="191"
                                autocomplete="name"
                                placeholder="Nome ou apelido"
                                aria-describedby="beneficiary-note"
                            >
                        </div>

                        <small
                            id="beneficiary-note"
                            class="svc-help"
                        >
                            Digite o nome de quem vai receber o serviço, mesmo que não seja membro.
                        </small>
                    </label>
                    <div class="svc-field">
                        <label class="svc-label" for="beneficiary-whatsapp"><i class="ph ph-whatsapp-logo" aria-hidden="true"></i> WhatsApp do beneficiário</label>
                        <div class="svc-input person">
                            <span class="svc-input-icon" aria-hidden="true"><i class="ph ph-whatsapp-logo"></i></span>
                            <input id="beneficiary-whatsapp" type="tel" name="beneficiary_whatsapp" inputmode="tel"
                                autocomplete="tel-national" maxlength="25" value="{{ old('beneficiary_whatsapp') }}" placeholder="(38) 9 9999-9999">
                        </div>
                    </div>
                </div>
            </div>

            <footer class="svc-panel-actions">
                <button
                    class="svc-action"
                    type="button"
                    data-prev-step
                >
                    <i class="ph-fill ph-arrow-left"></i>
                    Voltar
                </button>

                <button
                    class="svc-action primary"
                    type="button"
                    data-next-step
                >
                    Continuar
                    <i class="ph-fill ph-arrow-right"></i>
                </button>
            </footer>
        </section>

        <section
            class="svc-panel schedule"
            data-wizard-step="3"
            hidden
        >
            <header class="svc-panel-head">
                <span
                    class="svc-panel-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-calendar-check"></i>
                </span>

                <div class="svc-panel-title">
                    <h2>Agendamento</h2>
                    <p>{{ $managementEntry ? 'Agende ou informe a data de execução, se conhecida.' : 'Dia, horário e local.' }}</p>
                </div>
            </header>

            <div class="svc-panel-body">
                @if($managementEntry)
                    <label class="svc-field">
                        <span class="svc-label">Data da execução (opcional)</span>
                        <input type="date" name="execution_date" value="{{ old('execution_date') }}" max="{{ today()->toDateString() }}">
                    </label>
                @endif
                <input
                    id="scheduled-at"
                    type="hidden"
                    name="scheduled_at"
                    value="{{ $scheduledValue }}"
                >

                <input
                    id="scheduled-date-value"
                    type="hidden"
                    value="{{ $scheduledDateValue }}"
                >

                <input
                    id="scheduled-time-value"
                    type="hidden"
                    value="{{ $scheduledTimeValue }}"
                >

                <div class="svc-when">
                    <div class="svc-field">
                        <span class="svc-label">
                            <i class="ph-fill ph-calendar-blank"></i>
                            Dia
                        </span>

                        <button
                            id="scheduled-date-trigger"
                            class="svc-temporal-trigger date"
                            type="button"
                            aria-haspopup="dialog"
                        >
                            <span
                                class="svc-trigger-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-calendar-blank"></i>
                            </span>

                            <span class="svc-trigger-copy">
                                <span
                                    id="scheduled-date-text"
                                    class="svc-trigger-value"
                                >
                                    Escolher dia
                                </span>

                                <span
                                    id="scheduled-date-meta"
                                    class="svc-trigger-meta"
                                    hidden
                                ></span>
                            </span>

                            <span
                                class="svc-trigger-caret"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-caret-down"></i>
                            </span>
                        </button>
                    </div>

                    <div class="svc-field">
                        <span class="svc-label">
                            <i class="ph-fill ph-clock"></i>
                            Horário
                        </span>

                        <button
                            id="scheduled-time-trigger"
                            class="svc-temporal-trigger time"
                            type="button"
                            aria-haspopup="dialog"
                        >
                            <span
                                class="svc-trigger-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-clock"></i>
                            </span>

                            <span class="svc-trigger-copy">
                                <span
                                    id="scheduled-time-text"
                                    class="svc-trigger-value"
                                >
                                    Escolher horário
                                </span>
                            </span>

                            <span
                                class="svc-trigger-caret"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-caret-down"></i>
                            </span>
                        </button>
                    </div>
                </div>

                <label class="svc-field">
                    <span class="svc-label">
                        <i class="ph-fill ph-map-pin"></i>
                        Local
                    </span>

                    <div class="svc-input location">
                        <span
                            class="svc-input-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-fill ph-map-pin"></i>
                        </span>

                        <input
                            id="service-location"
                            name="location"
                            value="{{ old('location') }}"
                            maxlength="191"
                            placeholder="Onde será feito?"
                        >
                    </div>
                </label>
            </div>

            <footer class="svc-panel-actions">
                <button
                    class="svc-action"
                    type="button"
                    data-prev-step
                >
                    <i class="ph-fill ph-arrow-left"></i>
                    Voltar
                </button>

                <button
                    class="svc-action primary"
                    type="button"
                    data-next-step
                >
                    Continuar
                    <i class="ph-fill ph-arrow-right"></i>
                </button>
            </footer>
        </section>

        <section
            class="svc-panel finish"
            data-wizard-step="4"
            hidden
        >
            <header class="svc-panel-head">
                <span
                    class="svc-panel-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-check-circle"></i>
                </span>

                <div class="svc-panel-title">
                    <h2>Finalizar</h2>
                    <p>Confira e crie a ordem.</p>
                </div>
            </header>

            <div class="svc-panel-body">
                @foreach($versions as $version)
                    @php
                        $orderFields = $version
                            ->fields
                            ->where('phase', 'order')
                            ->filter(
                                fn ($field) =>
                                    $isOperator
                                        ? $field->visible_to_management
                                        : (
                                            $field->visible_to_provider
                                            && $field->editable_by_provider
                                        )
                            );
                    @endphp

                    @if($orderFields->isNotEmpty())
                        <div
                            class="svc-dynamic-fields"
                            data-version-fields="{{ $version->id }}"
                            hidden
                        >
                            @foreach($orderFields as $field)
                                @include('services._order-field', ['field' => $field])
                            @endforeach
                        </div>
                    @endif
                @endforeach

                <dl class="svc-review">
                    <div class="svc-review-item">
                        <span class="svc-review-icon">
                            <i class="ph-fill ph-wrench"></i>
                        </span>

                        <span class="svc-review-copy">
                            <small>Serviço</small>
                            <strong id="review-service">—</strong>
                        </span>
                    </div>

                    <div class="svc-review-item">
                        <span class="svc-review-icon">
                            <i class="ph-fill ph-user-circle"></i>
                        </span>

                        <span class="svc-review-copy">
                            <small>Pessoa</small>
                            <strong id="review-person">—</strong>
                        </span>
                    </div>

                    <div class="svc-review-item">
                        <span class="svc-review-icon">
                            <i class="ph-fill ph-calendar-check"></i>
                        </span>

                        <span class="svc-review-copy">
                            <small>Quando</small>
                            <strong id="review-when">—</strong>
                        </span>
                    </div>

                    <div class="svc-review-item">
                        <span class="svc-review-icon">
                            <i class="ph-fill ph-map-pin"></i>
                        </span>

                        <span class="svc-review-copy">
                            <small>Local</small>
                            <strong id="review-location">—</strong>
                        </span>
                    </div>
                </dl>
            </div>

            <footer class="svc-panel-actions">
                <button
                    class="svc-action"
                    type="button"
                    data-prev-step
                >
                    <i class="ph-fill ph-arrow-left"></i>
                    Voltar
                </button>

                <button
                    id="create-order-button"
                    class="svc-action create"
                    type="submit"
                >
                    <i class="ph-fill ph-check-circle"></i>
                    Criar ordem
                </button>
            </footer>
        </section>
    </form>
        </div>
    </div>
</div>

<dialog
    class="svc-dialog"
    id="svc-picker-dialog"
    data-back-close
    aria-label="Escolher opção"
>
    <div class="svc-dialog-layout">
        <header class="svc-dialog-head">
            <div class="svc-dialog-head-copy">
                <small>Escolher</small>
                <strong id="svc-picker-title">
                    Escolha uma opção
                </strong>
            </div>

            <button
                class="svc-dialog-close"
                type="button"
                data-close-dialog="svc-picker-dialog"
                aria-label="Fechar"
            >
                <i class="ph-fill ph-x"></i>
            </button>
        </header>

        <div class="svc-picker-body">
            <label class="svc-picker-search">
                <i class="ph-fill ph-magnifying-glass"></i>

                <input
                    id="svc-picker-search"
                    type="search"
                    aria-label="Buscar opções"
                    placeholder="Buscar"
                    autocomplete="off"
                >
            </label>

            <div
                id="svc-picker-options"
                class="svc-picker-options"
            ></div>
        </div>

        <div></div>
    </div>
</dialog>

<dialog
    class="svc-dialog"
    id="svc-date-dialog"
    data-back-close
    aria-label="Escolher dia"
>
    <div class="svc-dialog-layout">
        <header class="svc-dialog-head">
            <div class="svc-dialog-head-copy">
                <small>Agendamento</small>
                <strong id="svc-date-dialog-title">
                    Escolher dia
                </strong>
            </div>

            <button
                class="svc-dialog-close"
                type="button"
                data-close-dialog="svc-date-dialog"
                aria-label="Fechar"
            >
                <i class="ph-fill ph-x"></i>
            </button>
        </header>

        <div class="svc-calendar-body">
            <div class="svc-calendar-nav">
                <button
                    id="svc-calendar-prev"
                    type="button"
                    aria-label="Mês anterior"
                >
                    <i class="ph-fill ph-caret-left"></i>
                </button>

                <strong
                    id="svc-calendar-month"
                    class="svc-calendar-month"
                ></strong>

                <button
                    id="svc-calendar-next"
                    type="button"
                    aria-label="Próximo mês"
                >
                    <i class="ph-fill ph-caret-right"></i>
                </button>
            </div>

            <div class="svc-calendar-week" aria-hidden="true">
                <span>Dom</span>
                <span>Seg</span>
                <span>Ter</span>
                <span>Qua</span>
                <span>Qui</span>
                <span>Sex</span>
                <span>Sáb</span>
            </div>

            <div
                id="svc-calendar-grid"
                class="svc-calendar-grid"
            ></div>
        </div>

        <footer class="svc-dialog-foot">
            <button
                id="svc-calendar-today"
                class="svc-dialog-button"
                type="button"
            >
                Hoje
            </button>
        </footer>
    </div>
</dialog>

<dialog
    class="svc-dialog"
    id="svc-time-dialog"
    data-back-close
    aria-label="Escolher horário"
>
    <div class="svc-dialog-layout">
        <header class="svc-dialog-head">
            <div class="svc-dialog-head-copy">
                <small>Agendamento</small>
                <strong id="svc-time-dialog-title">
                    Escolher horário
                </strong>
            </div>

            <button
                class="svc-dialog-close"
                type="button"
                data-close-dialog="svc-time-dialog"
                aria-label="Fechar"
            >
                <i class="ph-fill ph-x"></i>
            </button>
        </header>

        <div class="svc-time-body">
            <div
                id="svc-time-preview"
                class="svc-time-preview"
                aria-live="polite"
            >
                08:00
            </div>

            <div class="svc-time-columns">
                <section class="svc-time-column">
                    <span class="svc-time-column-title">
                        Hora
                    </span>

                    <div
                        id="svc-hour-grid"
                        class="svc-time-wheel"
                    ></div>
                </section>

                <section class="svc-time-column">
                    <span class="svc-time-column-title">
                        Minutos
                    </span>

                    <div
                        id="svc-minute-grid"
                        class="svc-time-wheel"
                    ></div>
                </section>
            </div>
        </div>

        <footer class="svc-dialog-foot">
            <button
                id="svc-time-confirm"
                class="svc-dialog-button primary"
                type="button"
            >
                Usar horário
            </button>
        </footer>
    </div>
</dialog>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const whatsapp = document.getElementById('beneficiary-whatsapp');
    function formatWhatsapp() {
        const raw = whatsapp.value;
        const caret = whatsapp.selectionStart ?? raw.length;
        const rawDigits = raw.replace(/\D/g, '');
        const prefixLength = rawDigits.startsWith('55') && (/^\s*\+55/.test(raw) || rawDigits.length > 11) ? 2 : 0;
        const digits = rawDigits.slice(prefixLength, prefixLength + 11);
        const digitPosition = Math.max(0, raw.slice(0, caret).replace(/\D/g, '').length - prefixLength);
        const local = digits.slice(2);
        const mobile = local.startsWith('9') || local.length === 9;
        const subscriber = mobile ? local.slice(1) : local;
        const formatted = (digits.length > 0 ? '(' + digits.slice(0, 2) : '')
            + (local ? ') ' + (mobile ? local[0] + ' ' : '') + subscriber.slice(0, 4) : '')
            + (subscriber.length > 4 ? '-' + subscriber.slice(4) : '');
        whatsapp.value = formatted;
        if (document.activeElement === whatsapp) {
            let position = 0;
            let count = 0;
            while (position < formatted.length && count < digitPosition) {
                if (/\d/.test(formatted[position++])) count++;
            }
            whatsapp.setSelectionRange(position, position);
        }
    }
    whatsapp?.addEventListener('input', formatWhatsapp);
    if (whatsapp) formatWhatsapp();
    const managementEntry = {{ \Illuminate\Support\Js::from($managementEntry) }};
    const form =
        document.getElementById('service-order-create-form');

    const serviceSelect =
        document.getElementById('service-version');

    const providerSelect =
        document.getElementById('service-provider');

    const associateSelect =
        document.getElementById('associate-select');

    const beneficiaryInput =
        document.getElementById('beneficiary-name');

    const memberNote =
        document.getElementById('member-note');

    const beneficiaryNote =
        document.getElementById('beneficiary-note');

    const locationInput =
        document.getElementById('service-location');

    const scheduledAt =
        document.getElementById('scheduled-at');

    const scheduledDateValue =
        document.getElementById('scheduled-date-value');

    const scheduledTimeValue =
        document.getElementById('scheduled-time-value');

    const scheduledDateTrigger =
        document.getElementById('scheduled-date-trigger');

    const scheduledTimeTrigger =
        document.getElementById('scheduled-time-trigger');

    const scheduledDateText =
        document.getElementById('scheduled-date-text');

    const scheduledDateMeta =
        document.getElementById('scheduled-date-meta');

    const scheduledTimeText =
        document.getElementById('scheduled-time-text');

    const submitButton =
        document.getElementById('create-order-button');

    const panels = [
        ...document.querySelectorAll(
            '[data-wizard-step]'
        ),
    ];

    const stepButtons = [
        ...document.querySelectorAll(
            '[data-step-button]'
        ),
    ];

    const pickerDialog =
        document.getElementById('svc-picker-dialog');

    const pickerTitle =
        document.getElementById('svc-picker-title');

    const pickerSearch =
        document.getElementById('svc-picker-search');

    const pickerOptions =
        document.getElementById('svc-picker-options');

    const dateDialog =
        document.getElementById('svc-date-dialog');

    const dateDialogTitle =
        document.getElementById('svc-date-dialog-title');

    const calendarMonth =
        document.getElementById('svc-calendar-month');

    const calendarGrid =
        document.getElementById('svc-calendar-grid');

    const calendarPrev =
        document.getElementById('svc-calendar-prev');

    const calendarNext =
        document.getElementById('svc-calendar-next');

    const calendarToday =
        document.getElementById('svc-calendar-today');

    const timeDialog =
        document.getElementById('svc-time-dialog');

    const timeDialogTitle =
        document.getElementById('svc-time-dialog-title');

    const timePreview =
        document.getElementById('svc-time-preview');

    const hourGrid =
        document.getElementById('svc-hour-grid');

    const minuteGrid =
        document.getElementById('svc-minute-grid');

    const timeConfirm =
        document.getElementById('svc-time-confirm');

    const reviewService =
        document.getElementById('review-service');

    const reviewPerson =
        document.getElementById('review-person');

    const reviewWhen =
        document.getElementById('review-when');

    const reviewLocation =
        document.getElementById('review-location');

    const selectTriggers =
        new WeakMap();

    const temporalTriggers =
        new WeakMap();

    let currentStep = 1;
    let highestStep = 1;
    let activeSelect = null;

    let activeDateCallback = null;
    let calendarView = new Date();
    let calendarSelected = '';

    let activeTimeCallback = null;
    let chosenHour = '08';
    let chosenMinute = '00';

    const escapeHtml = value => {
        const node =
            document.createElement('div');

        node.textContent =
            String(value ?? '');

        return node.innerHTML;
    };

    const pad2 = value =>
        String(value).padStart(2, '0');

    const parseDateOnly = value => {
        const match =
            /^(\d{4})-(\d{2})-(\d{2})$/
                .exec(String(value || ''));

        if (!match) {
            return null;
        }

        return {
            year: Number(match[1]),
            month: Number(match[2]),
            day: Number(match[3]),
        };
    };

    const dateOnlyToString = (
        year,
        month,
        day
    ) => {
        return [
            year,
            pad2(month),
            pad2(day),
        ].join('-');
    };

    const formatDate = value => {
        const parts =
            parseDateOnly(value);

        if (!parts) {
            return 'Escolher dia';
        }

        return `${pad2(parts.day)}/${pad2(parts.month)}/${parts.year}`;
    };

    const weekdayFor = value => {
        const parts =
            parseDateOnly(value);

        if (!parts) {
            return '';
        }

        return new Intl.DateTimeFormat(
            'pt-BR',
            {
                weekday: 'long',
            }
        ).format(
            new Date(
                parts.year,
                parts.month - 1,
                parts.day
            )
        );
    };

    const formatTime = value => {
        const match =
            /^(\d{2}):(\d{2})/
                .exec(String(value || ''));

        return match
            ? `${match[1]}:${match[2]}`
            : 'Escolher horário';
    };

    const selectedOption = select => {
        if (!select) {
            return null;
        }

        return select.options[
            select.selectedIndex
        ] || null;
    };

    const optionPrimary = option => (
        option?.dataset.primary
        || option?.textContent
        || ''
    ).trim();

    const optionSecondary = option => (
        option?.dataset.secondary
        || ''
    ).trim();

    /* =====================================================
       DIALOGS + VOLTAR DO APARELHO
       ===================================================== */

    const directCloseDialog = dialog => {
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

    const closeOtherDialogs = except => {
        [
            pickerDialog,
            dateDialog,
            timeDialog,
        ].forEach(dialog => {
            if (
                dialog
                && dialog !== except
                && dialog.hasAttribute('open')
            ) {
                directCloseDialog(dialog);
            }
        });
    };

    const openManagedDialog = dialog => {
        if (!dialog) {
            return;
        }

        closeOtherDialogs(dialog);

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
            history.state?.svcDialog
            !== dialog.id
        ) {
            history.pushState(
                {
                    ...(history.state || {}),
                    svcDialog: dialog.id,
                },
                '',
                window.location.href
            );
        }
    };

    const requestCloseDialog = dialog => {
        if (!dialog) {
            return;
        }

        if (
            history.state?.svcDialog
            === dialog.id
        ) {
            history.back();
            return;
        }

        directCloseDialog(dialog);
    };

    window.addEventListener(
        'popstate',
        () => {
            [
                pickerDialog,
                dateDialog,
                timeDialog,
            ].forEach(dialog => {
                if (
                    dialog?.hasAttribute('open')
                ) {
                    directCloseDialog(dialog);
                }
            });
        }
    );

    document
        .querySelectorAll(
            '[data-close-dialog]'
        )
        .forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    requestCloseDialog(
                        document.getElementById(
                            button.dataset.closeDialog
                        )
                    );
                }
            );
        });

    [
        pickerDialog,
        dateDialog,
        timeDialog,
    ].forEach(dialog => {
        dialog?.addEventListener(
            'cancel',
            event => {
                event.preventDefault();
                requestCloseDialog(dialog);
            }
        );

        dialog?.addEventListener(
            'click',
            event => {
                if (event.target === dialog) {
                    requestCloseDialog(dialog);
                }
            }
        );
    });

    /* =====================================================
       SELECT CUSTOM
       ===================================================== */

    const updateSelectTrigger = select => {
        const trigger =
            selectTriggers.get(select);

        if (!trigger) {
            return;
        }

        const option =
            selectedOption(select);

        const value =
            optionPrimary(option)
            || 'Escolher';

        const meta =
            optionSecondary(option);

        const valueNode =
            trigger.querySelector(
                '.svc-trigger-value'
            );

        const metaNode =
            trigger.querySelector(
                '.svc-trigger-meta'
            );

        valueNode.textContent =
            value;

        valueNode.classList.toggle(
            'placeholder',
            !select.value
        );

        metaNode.textContent =
            meta;

        metaNode.hidden =
            !meta;

        trigger.classList.toggle(
            'filled',
            Boolean(select.value)
        );

        trigger.disabled =
            select.disabled;

        if (select.value) {
            trigger.classList.remove(
                'invalid'
            );

            trigger
                .parentElement
                ?.querySelector(
                    '.svc-custom-error'
                )
                ?.remove();
        }
    };

    const renderSelectOptions = (
        select,
        query = ''
    ) => {
        const normalized =
            query
                .trim()
                .toLocaleLowerCase('pt-BR');

        const options = [
            ...select.options,
        ].filter(option => {
            if (option.disabled || option.hidden) return false;
            if (!normalized) {
                return true;
            }

            const text = (
                option.dataset.search
                || [
                    optionPrimary(option),
                    optionSecondary(option),
                    option.textContent,
                ].join(' ')
            ).toLocaleLowerCase('pt-BR');

            return text.includes(normalized);
        });

        pickerOptions.innerHTML = '';

        if (!options.length) {
            pickerOptions.innerHTML = `
                <div class="svc-picker-empty">
                    Nenhum resultado.
                </div>
            `;
            return;
        }

        options.forEach(option => {
            const button =
                document.createElement('button');

            button.type = 'button';
            button.className =
                'svc-picker-option';

            if (option.selected) {
                button.classList.add(
                    'selected'
                );
            }

            const primary =
                optionPrimary(option);

            const secondary =
                optionSecondary(option);

            const icon =
                option.dataset.optionIcon
                || select.dataset.pickerIcon
                || 'ph-list';

            button.innerHTML = `
                <span class="svc-picker-option-icon">
                    <i class="ph-fill ${escapeHtml(icon)}"></i>
                </span>

                <span class="svc-picker-option-copy">
                    <strong>${escapeHtml(primary)}</strong>
                    ${
                        secondary
                            ? `<small>${escapeHtml(secondary)}</small>`
                            : ''
                    }
                </span>

                <span class="svc-picker-option-check">
                    ${
                        option.selected
                            ? '<i class="ph-fill ph-check-circle"></i>'
                            : ''
                    }
                </span>
            `;

            button.addEventListener(
                'click',
                () => {
                    select.value =
                        option.value;

                    select.dispatchEvent(
                        new Event(
                            'change',
                            {
                                bubbles: true,
                            }
                        )
                    );

                    updateSelectTrigger(select);
                    requestCloseDialog(pickerDialog);
                }
            );

            pickerOptions.appendChild(button);
        });
    };

    const openSelect = select => {
        if (!select || select.disabled) {
            return;
        }

        activeSelect = select;

        pickerTitle.textContent =
            select.dataset.pickerTitle
            || 'Escolher';

        pickerSearch.value = '';

        renderSelectOptions(select);

        openManagedDialog(pickerDialog);

        if (
            window.matchMedia(
                '(min-width: 701px)'
            ).matches
        ) {
            window.setTimeout(
                () => pickerSearch.focus(),
                40
            );
        }
    };

    const enhanceSelect = select => {
        if (
            !select
            || select.dataset.enhanced === '1'
        ) {
            return;
        }

        select.dataset.enhanced = '1';

        select.dataset.customRequired =
            select.required ? '1' : '0';

        select.required = false;

        select.classList.add(
            'svc-native-select'
        );

        const trigger =
            document.createElement('button');

        trigger.type = 'button';
        trigger.className =
            'svc-select-trigger';

        trigger.dataset.tone =
            select.dataset.pickerTone
            || 'blue';

        const icon =
            select.dataset.pickerIcon
            || 'ph-list';

        trigger.innerHTML = `
            <span class="svc-trigger-icon">
                <i class="ph-fill ${escapeHtml(icon)}"></i>
            </span>

            <span class="svc-trigger-copy">
                <span class="svc-trigger-value"></span>
                <span
                    class="svc-trigger-meta"
                    hidden
                ></span>
            </span>

            <span class="svc-trigger-caret">
                <i class="ph-fill ph-caret-down"></i>
            </span>
        `;

        select.insertAdjacentElement(
            'afterend',
            trigger
        );

        selectTriggers.set(
            select,
            trigger
        );

        trigger.addEventListener(
            'click',
            () => openSelect(select)
        );

        select.addEventListener(
            'change',
            () => updateSelectTrigger(select)
        );

        updateSelectTrigger(select);
    };

    pickerSearch?.addEventListener(
        'input',
        () => {
            if (activeSelect) {
                renderSelectOptions(
                    activeSelect,
                    pickerSearch.value
                );
            }
        }
    );

    /* =====================================================
       CALENDÁRIO
       ===================================================== */

    const renderCalendar = () => {
        const year =
            calendarView.getFullYear();

        const month =
            calendarView.getMonth();

        calendarMonth.textContent =
            new Intl.DateTimeFormat(
                'pt-BR',
                {
                    month: 'long',
                    year: 'numeric',
                }
            ).format(
                new Date(year, month, 1)
            );

        const first =
            new Date(year, month, 1);

        const start =
            new Date(
                year,
                month,
                1 - first.getDay()
            );

        const today =
            new Date();

        const todayValue =
            dateOnlyToString(
                today.getFullYear(),
                today.getMonth() + 1,
                today.getDate()
            );

        calendarGrid.innerHTML = '';

        for (
            let index = 0;
            index < 42;
            index += 1
        ) {
            const current =
                new Date(
                    start.getFullYear(),
                    start.getMonth(),
                    start.getDate() + index
                );

            const value =
                dateOnlyToString(
                    current.getFullYear(),
                    current.getMonth() + 1,
                    current.getDate()
                );

            const button =
                document.createElement('button');

            button.type = 'button';
            button.className =
                'svc-calendar-day';

            button.textContent =
                String(current.getDate());

            if (
                current.getMonth()
                !== month
            ) {
                button.classList.add(
                    'outside'
                );
            }

            if (current.getDay() === 0) {
                button.classList.add(
                    'sunday'
                );
            }

            if (value === todayValue) {
                button.classList.add(
                    'today'
                );
            }

            if (
                value
                === calendarSelected
            ) {
                button.classList.add(
                    'selected'
                );
            }

            button.addEventListener(
                'click',
                () => {
                    calendarSelected =
                        value;

                    activeDateCallback?.(
                        value
                    );

                    requestCloseDialog(
                        dateDialog
                    );
                }
            );

            calendarGrid.appendChild(
                button
            );
        }
    };

    const openDatePicker = (
        value,
        title,
        callback
    ) => {
        calendarSelected =
            value || '';

        const parsed =
            parseDateOnly(value);

        if (parsed) {
            calendarView =
                new Date(
                    parsed.year,
                    parsed.month - 1,
                    1
                );
        } else {
            const now =
                new Date();

            calendarView =
                new Date(
                    now.getFullYear(),
                    now.getMonth(),
                    1
                );
        }

        activeDateCallback =
            callback;

        dateDialogTitle.textContent =
            title || 'Escolher dia';

        renderCalendar();
        openManagedDialog(dateDialog);
    };

    calendarPrev?.addEventListener(
        'click',
        () => {
            calendarView =
                new Date(
                    calendarView.getFullYear(),
                    calendarView.getMonth() - 1,
                    1
                );

            renderCalendar();
        }
    );

    calendarNext?.addEventListener(
        'click',
        () => {
            calendarView =
                new Date(
                    calendarView.getFullYear(),
                    calendarView.getMonth() + 1,
                    1
                );

            renderCalendar();
        }
    );

    calendarToday?.addEventListener(
        'click',
        () => {
            const now =
                new Date();

            const value =
                dateOnlyToString(
                    now.getFullYear(),
                    now.getMonth() + 1,
                    now.getDate()
                );

            activeDateCallback?.(value);
            requestCloseDialog(dateDialog);
        }
    );

    /* =====================================================
       HORÁRIO
       ===================================================== */

    const updateTimePreview = () => {
        timePreview.textContent =
            `${chosenHour}:${chosenMinute}`;

        hourGrid
            .querySelectorAll(
                '.svc-time-option'
            )
            .forEach(button => {
                button.classList.toggle(
                    'selected',
                    button.dataset.value
                        === chosenHour
                );
            });

        minuteGrid
            .querySelectorAll(
                '.svc-time-option'
            )
            .forEach(button => {
                button.classList.toggle(
                    'selected',
                    button.dataset.value
                        === chosenMinute
                );
            });
    };

    const centerTimeWheel = (
        wheel,
        value
    ) => {
        const selected = [
            ...wheel.querySelectorAll(
                '.svc-time-option'
            ),
        ].find(
            button =>
                button.dataset.value
                === value
        );

        if (!selected) {
            return;
        }

        wheel.scrollTop =
            Math.max(
                0,
                selected.offsetTop
                - (
                    wheel.clientHeight
                    - selected.offsetHeight
                ) / 2
            );
    };

    const renderTimeOptions = () => {
        hourGrid.innerHTML = '';

        for (
            let hour = 0;
            hour < 24;
            hour += 1
        ) {
            const value =
                pad2(hour);

            const button =
                document.createElement('button');

            button.type = 'button';
            button.className =
                'svc-time-option';

            button.dataset.value =
                value;

            button.textContent =
                value;

            button.addEventListener(
                'click',
                () => {
                    chosenHour =
                        value;

                    updateTimePreview();
                }
            );

            hourGrid.appendChild(
                button
            );
        }

        const minuteValues =
            new Set([
                '00',
                '05',
                '10',
                '15',
                '20',
                '25',
                '30',
                '35',
                '40',
                '45',
                '50',
                '55',
                chosenMinute,
            ]);

        const sortedMinutes = [
            ...minuteValues,
        ].sort(
            (a, b) =>
                Number(a) - Number(b)
        );

        minuteGrid.innerHTML = '';

        sortedMinutes.forEach(value => {
            const button =
                document.createElement('button');

            button.type = 'button';
            button.className =
                'svc-time-option';

            button.dataset.value =
                value;

            button.textContent =
                value;

            button.addEventListener(
                'click',
                () => {
                    chosenMinute =
                        value;

                    updateTimePreview();
                }
            );

            minuteGrid.appendChild(
                button
            );
        });

        updateTimePreview();
    };

    const openTimePicker = (
        value,
        title,
        callback
    ) => {
        const match =
            /^(\d{2}):(\d{2})/
                .exec(String(value || ''));

        chosenHour =
            match?.[1] || '08';

        chosenMinute =
            match?.[2] || '00';

        activeTimeCallback =
            callback;

        timeDialogTitle.textContent =
            title || 'Escolher horário';

        renderTimeOptions();
        openManagedDialog(timeDialog);

        window.requestAnimationFrame(
            () => {
                centerTimeWheel(
                    hourGrid,
                    chosenHour
                );

                centerTimeWheel(
                    minuteGrid,
                    chosenMinute
                );
            }
        );
    };

    timeConfirm?.addEventListener(
        'click',
        () => {
            activeTimeCallback?.(
                `${chosenHour}:${chosenMinute}`
            );

            requestCloseDialog(timeDialog);
        }
    );

    /* =====================================================
       DATA / HORA DO AGENDAMENTO
       ===================================================== */

    const syncScheduledAt = () => {
        const date =
            scheduledDateValue?.value
            || '';

        const time =
            scheduledTimeValue?.value
            || '';

        scheduledAt.value =
            date && time
                ? `${date}T${time}`
                : '';

        scheduledDateText.textContent =
            formatDate(date);

        scheduledDateText.classList.toggle(
            'placeholder',
            !date
        );

        scheduledDateTrigger.classList.toggle(
            'filled',
            Boolean(date)
        );

        scheduledTimeText.textContent =
            formatTime(time);

        scheduledTimeText.classList.toggle(
            'placeholder',
            !time
        );

        scheduledTimeTrigger.classList.toggle(
            'filled',
            Boolean(time)
        );

        const weekday =
            weekdayFor(date);

        scheduledDateMeta.textContent =
            weekday;

        scheduledDateMeta.hidden =
            !weekday;
    };

    scheduledDateTrigger?.addEventListener(
        'click',
        () => {
            openDatePicker(
                scheduledDateValue.value,
                'Escolher dia',
                value => {
                    scheduledDateValue.value =
                        value;

                    syncScheduledAt();
                    updateReview();
                }
            );
        }
    );

    scheduledTimeTrigger?.addEventListener(
        'click',
        () => {
            openTimePicker(
                scheduledTimeValue.value,
                'Escolher horário',
                value => {
                    scheduledTimeValue.value =
                        value;

                    syncScheduledAt();
                    updateReview();
                }
            );
        }
    );

    /* =====================================================
       CAMPOS DINÂMICOS DATE/TIME
       ===================================================== */

    const updateTemporalTrigger = input => {
        const trigger =
            temporalTriggers.get(input);

        if (!trigger) {
            return;
        }

        const valueNode =
            trigger.querySelector(
                '.svc-trigger-value'
            );

        valueNode.textContent =
            input.type === 'date'
                ? formatDate(input.value)
                : formatTime(input.value);

        valueNode.classList.toggle(
            'placeholder',
            !input.value
        );

        trigger.classList.toggle(
            'filled',
            Boolean(input.value)
        );

        trigger.disabled =
            input.disabled;
    };

    const enhanceTemporalInput = input => {
        if (
            !input
            || input.dataset.temporalEnhanced
                === '1'
            || !['date', 'time']
                .includes(input.type)
        ) {
            return;
        }

        input.dataset.temporalEnhanced =
            '1';

        input.dataset.customRequired =
            input.required ? '1' : '0';

        input.required = false;

        input.classList.add(
            'svc-native-temporal'
        );

        const trigger =
            document.createElement('button');

        trigger.type = 'button';

        trigger.className =
            `svc-temporal-trigger ${input.type}`;

        const isDate =
            input.type === 'date';

        trigger.innerHTML = `
            <span class="svc-trigger-icon">
                <i class="ph-fill ${isDate ? 'ph-calendar-blank' : 'ph-clock'}"></i>
            </span>

            <span class="svc-trigger-copy">
                <span class="svc-trigger-value"></span>
            </span>

            <span class="svc-trigger-caret">
                <i class="ph-fill ph-caret-down"></i>
            </span>
        `;

        input.insertAdjacentElement(
            'afterend',
            trigger
        );

        temporalTriggers.set(
            input,
            trigger
        );

        trigger.addEventListener(
            'click',
            () => {
                const label =
                    input
                        .closest('label')
                        ?.textContent
                        ?.replace(/\s+/g, ' ')
                        ?.trim()
                    || (
                        isDate
                            ? 'Escolher dia'
                            : 'Escolher horário'
                    );

                if (isDate) {
                    openDatePicker(
                        input.value,
                        label,
                        value => {
                            input.value =
                                value;

                            input.dispatchEvent(
                                new Event(
                                    'change',
                                    {
                                        bubbles: true,
                                    }
                                )
                            );

                            updateTemporalTrigger(
                                input
                            );
                        }
                    );
                } else {
                    openTimePicker(
                        input.value,
                        label,
                        value => {
                            input.value =
                                value;

                            input.dispatchEvent(
                                new Event(
                                    'change',
                                    {
                                        bubbles: true,
                                    }
                                )
                            );

                            updateTemporalTrigger(
                                input
                            );
                        }
                    );
                }
            }
        );

        input.addEventListener(
            'change',
            () => {
                updateTemporalTrigger(input);
            }
        );

        updateTemporalTrigger(input);
    };

    /* =====================================================
       REGRAS DA ORDEM
       ===================================================== */

    const syncOrderRules = () => {
        const serviceOption =
            selectedOption(serviceSelect);

        if (managementEntry && providerSelect) {
            const serviceId = serviceOption?.dataset.serviceId;
            for (const option of providerSelect.options) {
                option.disabled = !!(option.value && serviceId && !option.dataset.services.split(',').includes(serviceId));
            }
            if (selectedOption(providerSelect)?.disabled) providerSelect.value = '';
            providerSelect.dataset.customRequired = serviceOption?.dataset.payable || '0';
        }
        const memberRequired = serviceOption?.dataset.membersOnly === '1';
        const hasMember = Boolean(associateSelect?.value);

        if (associateSelect) {
            if (associateSelect.dataset.enhanced === '1') {
                associateSelect.dataset.customRequired = memberRequired ? '1' : '0';
            } else {
                associateSelect.required = memberRequired;
            }
        }

        if (memberNote) {
            memberNote.textContent =
                memberRequired
                    ? 'obrigatório'
                    : 'opcional';

            memberNote.className =
                memberRequired
                    ? 'svc-note required'
                    : 'svc-note';
        }

        if (beneficiaryInput) {
            beneficiaryInput.required = !memberRequired && !hasMember;
            beneficiaryInput.setCustomValidity(
                beneficiaryInput.required && !beneficiaryInput.value.trim()
                    ? 'Informe o nome do beneficiário.'
                    : ''
            );
        }

        if (beneficiaryNote) {
            beneficiaryNote.textContent =
                hasMember
                    ? 'Se deixar em branco, usaremos o nome do membro.'
                    : memberRequired
                        ? 'Este serviço é exclusivo para membros. Escolha um membro acima.'
                        : 'Digite o nome de quem vai receber o serviço, mesmo que não seja membro.';
        }

        document
            .querySelectorAll(
                '[data-version-fields]'
            )
            .forEach(group => {
                const visible =
                    group.dataset.versionFields
                    === serviceSelect?.value;

                group.hidden =
                    !visible;

                group
                    .querySelectorAll(
                        'input,select,textarea,button'
                    )
                    .forEach(field => {
                        field.disabled =
                            !visible;
                    });

                group
                    .querySelectorAll(
                        'select'
                    )
                    .forEach(
                        updateSelectTrigger
                    );

                group
                    .querySelectorAll(
                        'input[type="date"],input[type="time"]'
                    )
                    .forEach(
                        updateTemporalTrigger
                    );
            });

        updateSelectTrigger(
            associateSelect
        );

        updatePlainInputs();
        updateReview();
    };

    /* =====================================================
       VISUAL DOS INPUTS
       ===================================================== */

    const updatePlainInputs = () => {
        form
            .querySelectorAll(
                '.svc-input input, .svc-input textarea'
            )
            .forEach(input => {
                input
                    .closest('.svc-input')
                    ?.classList.toggle(
                        'filled',
                        Boolean(
                            String(
                                input.value
                                || ''
                            ).trim()
                        )
                    );
            });
    };

    /* =====================================================
       REVIEW
       ===================================================== */

    const updateReview = () => {
        const service =
            serviceSelect?.value
                ? optionPrimary(
                    selectedOption(serviceSelect)
                )
                : '—';

        const person =
            beneficiaryInput
                ?.value
                ?.trim()
            || (
                associateSelect?.value
                    ? optionPrimary(
                        selectedOption(
                            associateSelect
                        )
                    )
                    : ''
            )
            || '—';

        const date =
            scheduledDateValue?.value
                ? formatDate(
                    scheduledDateValue.value
                )
                : '';

        const time =
            scheduledTimeValue?.value
                ? formatTime(
                    scheduledTimeValue.value
                )
                : '';

        reviewService.textContent =
            service;

        reviewPerson.textContent =
            person;

        reviewWhen.textContent =
            date && time
                ? `${date} · ${time}`
                : '—';

        reviewLocation.textContent =
            locationInput
                ?.value
                ?.trim()
            || '—';
    };

    /* =====================================================
       VALIDAÇÃO
       ===================================================== */

    const clearCustomErrors = container => {
        container
            ?.querySelectorAll(
                '.svc-custom-error'
            )
            .forEach(
                node => node.remove()
            );

        container
            ?.querySelectorAll(
                '.invalid'
            )
            .forEach(
                node =>
                    node.classList.remove(
                        'invalid'
                    )
            );
    };

    const showCustomError = (
        trigger,
        message
    ) => {
        if (!trigger) {
            return;
        }

        trigger.classList.add(
            'invalid'
        );

        const error =
            document.createElement('span');

        error.className =
            'svc-custom-error';

        error.innerHTML = `
            <i class="ph-fill ph-warning-circle"></i>
            ${escapeHtml(message)}
        `;

        trigger.insertAdjacentElement(
            'afterend',
            error
        );
    };

    const validateContainer = container => {
        if (!container) {
            return true;
        }

        clearCustomErrors(container);

        let firstInvalid = null;

        container
            .querySelectorAll(
                'select[data-enhanced="1"]'
            )
            .forEach(select => {
                if (
                    select.disabled
                    || select.dataset.customRequired
                        !== '1'
                    || select.value
                ) {
                    return;
                }

                const trigger =
                    selectTriggers.get(select);

                showCustomError(
                    trigger,
                    select === associateSelect ? 'Este serviço exige um membro ativo.' : 'Escolha uma opção.'
                );

                firstInvalid ??=
                    trigger;
            });

        container
            .querySelectorAll(
                'input[data-temporal-enhanced="1"]'
            )
            .forEach(input => {
                if (
                    input.disabled
                    || input.dataset.customRequired
                        !== '1'
                    || input.value
                ) {
                    return;
                }

                const trigger =
                    temporalTriggers.get(input);

                showCustomError(
                    trigger,
                    input.type === 'date'
                        ? 'Escolha o dia.'
                        : 'Escolha o horário.'
                );

                firstInvalid ??=
                    trigger;
            });

        const plainRequired = [
            ...container.querySelectorAll(
                'input[required]:not([type="hidden"]):not(.svc-native-temporal), textarea[required]'
            ),
        ].filter(
            field => !field.disabled
        );

        for (
            const field of plainRequired
        ) {
            if (field.checkValidity()) {
                continue;
            }

            firstInvalid ??=
                field;

            break;
        }

        if (
            container.dataset.wizardStep
            === '3'
        ) {
            if (
                !scheduledDateValue.value && (!managementEntry || scheduledTimeValue.value)
            ) {
                showCustomError(
                    scheduledDateTrigger,
                    'Escolha o dia.'
                );

                firstInvalid ??=
                    scheduledDateTrigger;
            }

            if (
                !scheduledTimeValue.value && (!managementEntry || scheduledDateValue.value)
            ) {
                showCustomError(
                    scheduledTimeTrigger,
                    'Escolha o horário.'
                );

                firstInvalid ??=
                    scheduledTimeTrigger;
            }
        }

        if (!firstInvalid) {
            return true;
        }

        firstInvalid.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        });

        if (
            typeof firstInvalid.focus
            === 'function'
        ) {
            firstInvalid.focus({
                preventScroll: true,
            });
        }

        if (
            firstInvalid instanceof
                HTMLInputElement
            || firstInvalid instanceof
                HTMLTextAreaElement
        ) {
            firstInvalid.reportValidity();
        }

        return false;
    };

    const validateStep = step => {
        const panel =
            panels.find(
                item =>
                    Number(
                        item.dataset.wizardStep
                    ) === step
            );

        return validateContainer(panel);
    };

    /* =====================================================
       WIZARD
       ===================================================== */

    const showStep = step => {
        currentStep =
            Math.max(
                1,
                Math.min(4, step)
            );

        highestStep =
            Math.max(
                highestStep,
                currentStep
            );

        panels.forEach(panel => {
            const panelStep =
                Number(
                    panel.dataset.wizardStep
                );

            panel.hidden =
                panelStep !== currentStep;
        });

        stepButtons.forEach(button => {
            const buttonStep =
                Number(
                    button.dataset.stepButton
                );

            button.classList.toggle(
                'current',
                buttonStep === currentStep
            );

            button.classList.toggle(
                'done',
                buttonStep < currentStep
                || buttonStep < highestStep
            );

            if (
                buttonStep === currentStep
            ) {
                button.setAttribute(
                    'aria-current',
                    'step'
                );
            } else {
                button.removeAttribute(
                    'aria-current'
                );
            }
        });

        // Sincroniza os indicadores visuais sem alterar o fluxo original.
        const progressLabel = document.getElementById('svc-current-step');
        const progressBar = document.getElementById('svc-order-progress');
        const progressFill = document.getElementById('svc-progress-fill');
        if (progressLabel) progressLabel.textContent = `${currentStep} de 4`;
        if (progressBar) progressBar.setAttribute('aria-valuenow', String(currentStep));
        if (progressFill) progressFill.style.width = `${currentStep * 25}%`;

        if (currentStep === 4) {
            updateReview();
        }

        window.scrollTo({
            top: 0,
            behavior: 'smooth',
        });
    };

    document
        .querySelectorAll(
            '[data-next-step]'
        )
        .forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    if (
                        !validateStep(
                            currentStep
                        )
                    ) {
                        return;
                    }

                    showStep(
                        currentStep + 1
                    );
                }
            );
        });

    document
        .querySelectorAll(
            '[data-prev-step]'
        )
        .forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    showStep(
                        currentStep - 1
                    );
                }
            );
        });

    stepButtons.forEach(button => {
        button.addEventListener(
            'click',
            () => {
                const target =
                    Number(
                        button.dataset.stepButton
                    );

                if (
                    target < currentStep
                    || target < highestStep
                ) {
                    showStep(target);
                }
            }
        );
    });

    /* =====================================================
       ENHANCE
       ===================================================== */

    form
        .querySelectorAll('select')
        .forEach(select => {
            if (!select.dataset.pickerTitle) {
                select.dataset.pickerTitle =
                    select
                        .closest('label')
                        ?.querySelector(
                            '.svc-label'
                        )
                        ?.textContent
                        ?.replace(/\s+/g, ' ')
                        ?.trim()
                    || 'Escolher';
            }

            if (!select.dataset.pickerIcon) {
                select.dataset.pickerIcon =
                    'ph-list';
            }

            enhanceSelect(select);
        });

    form
        .querySelectorAll(
            'input[type="date"], input[type="time"]'
        )
        .forEach(
            enhanceTemporalInput
        );

    serviceSelect?.addEventListener(
        'change',
        syncOrderRules
    );

    associateSelect?.addEventListener(
        'change',
        syncOrderRules
    );

    beneficiaryInput?.addEventListener(
        'input',
        () => {
            syncOrderRules();
        }
    );

    locationInput?.addEventListener(
        'input',
        () => {
            updatePlainInputs();
            updateReview();
        }
    );

    form.addEventListener(
        'change',
        () => {
            updatePlainInputs();
            updateReview();
        }
    );

    form.addEventListener(
        'submit',
        event => {
            syncScheduledAt();
            syncOrderRules();

            for (
                let step = 1;
                step <= 4;
                step += 1
            ) {
                if (
                    !validateStep(step)
                ) {
                    event.preventDefault();
                    showStep(step);
                    return;
                }
            }

            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
                return;
            }

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add(
                    'loading'
                );

                submitButton.innerHTML = `
                    <i class="ph-fill ph-spinner-gap"></i>
                    Criando…
                `;
            }
        }
    );

    syncScheduledAt();
    syncOrderRules();
    updatePlainInputs();
    updateReview();
    showStep(1);
});
</script>
@endsection
