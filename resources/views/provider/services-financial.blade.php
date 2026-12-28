@extends('layouts.campo')

@section('title', 'Financeiro')
@section(
    'page-title',
    ($operator ?? false)
        ? 'Remunerações dos prestadores'
        : 'Valores a receber'
)
@section(
    'user-role',
    ($operator ?? false)
        ? 'Operação de serviços'
        : 'Prestador'
)

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'provider',
        'financial',
        $tenantSlug
    );

    $isOperator = (bool) ($operator ?? false);

    $obligationTotal = method_exists($obligations, 'total')
        ? $obligations->total()
        : $obligations->count();
@endphp

@section('content')

@once
    <link
        rel="stylesheet"
        href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css"
    >
@endonce


<main class="service-finance">
    <header class="sf-head">
        <div class="sf-head-main">
            <span
                class="sf-head-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-hand-coins"></i>
            </span>

            <div class="sf-head-copy">
                <small>Serviços</small>

                <h1>
                    {{ $isOperator
                        ? 'Remunerações'
                        : 'Valores a receber' }}
                </h1>

                <p>
                    {{ $isOperator
                        ? 'Acompanhe os valores dos prestadores.'
                        : 'Acompanhe seus valores e solicite pagamentos.' }}
                </p>
            </div>
        </div>

        <span class="sf-head-count">
            <i class="ph-fill ph-list-checks"></i>

            {{ $obligationTotal }}
            {{ $obligationTotal === 1
                ? 'obrigação'
                : 'obrigações' }}
        </span>
    </header>

    <section
        class="sf-summary"
        aria-label="Resumo financeiro"
    >
        <div class="sf-summary-item">
            <span
                class="sf-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-receipt"></i>
            </span>

            <span class="sf-summary-copy">
                <small>Total devido</small>

                <strong>
                    R$ {{ number_format(
                        $summary['due'],
                        2,
                        ',',
                        '.'
                    ) }}
                </strong>
            </span>
        </div>

        <div class="sf-summary-item paid">
            <span
                class="sf-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-check-circle"></i>
            </span>

            <span class="sf-summary-copy">
                <small>Total pago</small>

                <strong>
                    R$ {{ number_format(
                        $summary['paid'],
                        2,
                        ',',
                        '.'
                    ) }}
                </strong>
            </span>
        </div>

        <div class="sf-summary-item balance">
            <span
                class="sf-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-clock-countdown"></i>
            </span>

            <span class="sf-summary-copy">
                <small>Saldo pendente</small>

                <strong>
                    R$ {{ number_format(
                        $summary['balance'],
                        2,
                        ',',
                        '.'
                    ) }}
                </strong>
            </span>
        </div>
    </section>

    <section class="sf-list">
        <header class="sf-list-head">
            <div class="sf-list-title">
                <span
                    class="sf-list-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-rows"></i>
                </span>

                <span class="sf-list-title-copy">
                    <strong>
                        {{ $isOperator
                            ? 'Remunerações registradas'
                            : 'Meus valores' }}
                    </strong>

                    <span>
                        {{
                            $isOperator
                                ? 'Valores devidos e pagos por obrigação.'
                                : 'Informe quanto deseja solicitar em cada saldo.'
                        }}
                    </span>
                </span>
            </div>

            <span class="sf-list-total">
                {{ $obligationTotal }}
                {{ $obligationTotal === 1
                    ? 'registro'
                    : 'registros' }}
            </span>
        </header>

        @if($obligations->isNotEmpty())
            <div class="sf-toolbar" role="search" aria-label="Filtrar remunerações nesta página">
                <label class="sf-search">
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    <input id="sf-search-input" type="search" placeholder="Beneficiário, prestador, serviço ou OS" autocomplete="off">
                    <button type="button" class="sf-search-clear" id="sf-search-clear" aria-label="Limpar busca" hidden>
                        <i class="ph ph-x" aria-hidden="true"></i>
                    </button>
                </label>
                <div class="sf-filter-chips" role="group" aria-label="Situação do pagamento">
                    <button type="button" class="sf-chip is-active" data-sf-filter="all" aria-pressed="true">Todas</button>
                    <button type="button" class="sf-chip" data-sf-filter="pending" aria-pressed="false">Com saldo</button>
                    <button type="button" class="sf-chip" data-sf-filter="paid" aria-pressed="false">Quitadas</button>
                </div>
            </div>
        @endif

        <form
            id="financial-payout-form"
            method="post"
            action="{{ route(
                'provider.financial.payout',
                $tenantSlug
            ) }}"
        >
            @csrf

            <input
                type="hidden"
                name="operation_key"
                value="{{ \Illuminate\Support\Str::uuid() }}"
            >

            @if($obligations->isEmpty())
                <div class="sf-empty">
                    <div class="sf-empty-inner">
                        <span
                            class="sf-empty-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-fill ph-hand-coins"></i>
                        </span>

                        <strong>
                            Nenhuma remuneração registrada
                        </strong>

                        <p>
                            Os valores das ordens aparecerão aqui.
                        </p>
                    </div>
                </div>
            @else
                <div class="sf-table-wrap">
                    <table
                        class="sf-table"
                        aria-label="Remunerações de serviços"
                    >
                        <thead>
                            <tr>
                                <th>Obrigação / OS</th>
                                <th>Data e beneficiário</th>

                                @if($isOperator)
                                    <th>Prestador</th>
                                @endif

                                <th>Serviço</th>
                                <th>Devido</th>
                                <th>Pago</th>
                                <th>Saldo</th>

                                @unless($isOperator)
                                    <th>Solicitar</th>
                                @endunless
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($obligations as $obligation)
                                @php
                                    $financialOrder =
                                        $obligation->execution->order;

                                    $beneficiaryName =
                                        $financialOrder
                                            ->beneficiary_snapshot['name']
                                        ?? 'Sem beneficiário';

                                    $providerName =
                                        $obligation->provider?->name
                                        ?? $financialOrder
                                            ->provider_snapshot['name']
                                        ?? '—';

                                    $serviceName =
                                        $financialOrder->service?->name
                                        ?? 'Serviço';

                                    $verificationIdentity = app(\App\Services\FinancialDocumentIdentityService::class)
                                        ->ensure($obligation, auth()->user());

                                    $sfStatus = $obligation->balance <= 0
                                        ? 'paid'
                                        : ((float) $obligation->paid_amount > 0 ? 'partial' : 'pending');
                                    $sfStatusLabel = match ($sfStatus) {
                                        'paid' => 'Quitado',
                                        'partial' => 'Pago parcial',
                                        default => 'Pendente',
                                    };
                                    $sfSearch = implode(' ', [$obligation->number, $financialOrder->number, $beneficiaryName, $providerName, $serviceName, $sfStatusLabel]);
                                @endphp

                                <tr data-sf-item data-sf-status="{{ $sfStatus === 'paid' ? 'paid' : 'pending' }}" data-sf-search="{{ $sfSearch }}">
                                    <td>
                                        <div class="sf-obligation">
                                            <strong>
                                                {{ $obligation->number }}
                                            </strong>

                                            <a
                                                href="{{ route(
                                                    'provider.orders.show',
                                                    [
                                                        $tenantSlug,
                                                        $financialOrder,
                                                    ]
                                                ) }}"
                                            >
                                                {{ str_starts_with((string) $financialOrder->number, 'OS') ? $financialOrder->number : 'OS ' . $financialOrder->number }}
                                            </a>

                                            @if($verificationIdentity)
                                                <a href="{{ route('financial-documents.show', $verificationIdentity->public_id) }}" target="_blank" rel="noopener">
                                                    <i class="ph-fill ph-qr-code"></i> Comprovante
                                                </a>
                                            @endif
                                        </div>
                                    </td>

                                    <td>
                                        <div class="sf-person">
                                            <strong>
                                                {{ $beneficiaryName }}
                                            </strong>

                                            <small>
                                                <span class="sf-date">
                                                    <i class="ph-fill ph-calendar-blank"></i>

                                                    {{
                                                        $financialOrder
                                                            ->scheduled_at
                                                            ?->format('d/m/Y')
                                                        ?? 'Sem data'
                                                    }}
                                                </span>
                                            </small>
                                        </div>
                                    </td>

                                    @if($isOperator)
                                        <td>
                                            <div class="sf-person">
                                                <strong>
                                                    {{ $providerName }}
                                                </strong>

                                                <small>Prestador</small>
                                            </div>
                                        </td>
                                    @endif

                                    <td>
                                        <div class="sf-service">
                                            <strong>
                                                {{ $serviceName }}
                                            </strong>

                                            <small>
                                                Ordem {{ $financialOrder->number }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="sf-money">
                                            R$ {{ number_format(
                                                $obligation->total_amount,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </span>
                                    </td>

                                    <td>
                                        <span class="sf-money paid">
                                            R$ {{ number_format(
                                                $obligation->paid_amount,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </span>
                                    </td>

                                    <td>
                                        <strong class="sf-money balance">
                                            R$ {{ number_format(
                                                $obligation->balance,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </strong>
                                    </td>

                                    @unless($isOperator)
                                        <td>
                                            @if($obligation->balance > 0)
                                                <label class="sf-request">
                                                    <span class="sf-request-box">
                                                        <span
                                                            class="sf-request-prefix"
                                                            aria-hidden="true"
                                                        >
                                                            R$
                                                        </span>

                                                        <input
                                                            aria-label="Valor a solicitar de {{ $obligation->number }}"
                                                            type="number"
                                                            step="0.01"
                                                            min="0"
                                                            max="{{ $obligation->balance }}"
                                                            name="amounts[{{ $obligation->id }}]"
                                                            inputmode="decimal"
                                                            placeholder="0,00"
                                                        >
                                                    </span>

                                                    <small class="sf-request-meta">
                                                        <span>Máx. R$ {{ number_format(
                                                            $obligation->balance,
                                                            2,
                                                            ',',
                                                            '.'
                                                        ) }}</span>
                                                        <button
                                                            type="button"
                                                            class="sf-fill-all"
                                                            data-sf-fill="{{ $obligation->id }}"
                                                            data-sf-max="{{ number_format((float) $obligation->balance, 2, '.', '') }}"
                                                        >Pedir tudo</button>
                                                    </small>
                                                </label>
                                            @else
                                                <span class="sf-paid-badge">
                                                    <i class="ph-fill ph-check-circle"></i>
                                                    Quitado
                                                </span>
                                            @endif
                                        </td>
                                    @endunless
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="sf-mobile">
                    @foreach($obligations as $obligation)
                        @php
                            $financialOrder =
                                $obligation->execution->order;

                            $beneficiaryName =
                                $financialOrder
                                    ->beneficiary_snapshot['name']
                                ?? 'Sem beneficiário';

                            $providerName =
                                $obligation->provider?->name
                                ?? $financialOrder
                                    ->provider_snapshot['name']
                                ?? '—';

                            $serviceName =
                                $financialOrder->service?->name
                                ?? 'Serviço';

                            $verificationIdentity = app(\App\Services\FinancialDocumentIdentityService::class)
                                ->ensure($obligation, auth()->user());

                            $sfStatus = $obligation->balance <= 0
                                ? 'paid'
                                : ((float) $obligation->paid_amount > 0 ? 'partial' : 'pending');
                            $sfStatusLabel = match ($sfStatus) {
                                'paid' => 'Quitado',
                                'partial' => 'Pago parcial',
                                default => 'Pendente',
                            };
                            $sfSearch = implode(' ', [$obligation->number, $financialOrder->number, $beneficiaryName, $providerName, $serviceName, $sfStatusLabel]);
                        @endphp

                        <article class="sf-mobile-item" data-sf-item data-sf-status="{{ $sfStatus === 'paid' ? 'paid' : 'pending' }}" data-sf-search="{{ $sfSearch }}">
                            <div class="sf-mobile-top">
                                <div class="sf-mobile-main">
                                    <strong>
                                        {{ $serviceName }}
                                    </strong>

                                    <div class="sf-mobile-badges">
                                        <a
                                            class="sf-ref-pill"
                                            href="{{ route(
                                                'provider.orders.show',
                                                [
                                                    $tenantSlug,
                                                    $financialOrder,
                                                ]
                                            ) }}"
                                        >
                                            <i class="ph ph-clipboard-text" aria-hidden="true"></i>
                                            {{ str_starts_with((string) $financialOrder->number, 'OS') ? $financialOrder->number : 'OS ' . $financialOrder->number }}
                                        </a>

                                        @if($verificationIdentity)
                                            <a class="sf-ref-pill is-proof" href="{{ route('financial-documents.show', $verificationIdentity->public_id) }}" target="_blank" rel="noopener">
                                                <i class="ph-fill ph-qr-code" aria-hidden="true"></i> Comprovante
                                            </a>
                                        @endif
                                    </div>

                                    <small class="sf-mobile-date">
                                        <i class="ph ph-calendar-blank" aria-hidden="true"></i>
                                        {{
                                            $financialOrder
                                                ->scheduled_at
                                                ?->format('d/m/Y')
                                            ?? 'Sem data'
                                        }}
                                        · {{ $obligation->number }}
                                    </small>
                                </div>

                                <span class="sf-status-pill is-{{ $sfStatus }}">
                                    <i class="ph-fill {{ $sfStatus === 'paid' ? 'ph-check-circle' : ($sfStatus === 'partial' ? 'ph-circle-half' : 'ph-clock-countdown') }}" aria-hidden="true"></i>
                                    {{ $sfStatusLabel }}
                                </span>
                            </div>

                            <div class="sf-mobile-grid">
                                <span class="sf-mobile-fact">
                                    <small>Beneficiário</small>
                                    <strong>
                                        {{ $beneficiaryName }}
                                    </strong>
                                </span>

                                @if($isOperator)
                                    <span class="sf-mobile-fact">
                                        <small>Prestador</small>
                                        <strong>
                                            {{ $providerName }}
                                        </strong>
                                    </span>
                                @endif
                            </div>

                            <div class="sf-mobile-values">
                                <span class="sf-mobile-value">
                                    <small>Devido</small>

                                    <strong>
                                        R$ {{ number_format(
                                            $obligation->total_amount,
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="sf-mobile-value paid">
                                    <small>Pago</small>

                                    <strong>
                                        R$ {{ number_format(
                                            $obligation->paid_amount,
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="sf-mobile-value balance">
                                    <small>Saldo</small>

                                    <strong>
                                        R$ {{ number_format(
                                            $obligation->balance,
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>
                            </div>

                            @unless($isOperator)
                                @if($obligation->balance > 0)
                                    <div class="sf-mobile-request">
                                        <label class="sf-request">
                                            <span class="sf-request-box">
                                                <span
                                                    class="sf-request-prefix"
                                                    aria-hidden="true"
                                                >
                                                    R$
                                                </span>

                                                <input
                                                    aria-label="Valor a solicitar de {{ $obligation->number }}"
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="{{ $obligation->balance }}"
                                                    name="amounts[{{ $obligation->id }}]"
                                                    inputmode="decimal"
                                                    placeholder="Valor a solicitar"
                                                    data-mobile-amount="{{ $obligation->id }}"
                                                >
                                            </span>

                                            <small class="sf-request-meta">
                                                <span>Até R$ {{ number_format(
                                                    $obligation->balance,
                                                    2,
                                                    ',',
                                                    '.'
                                                ) }}</span>
                                                <button
                                                    type="button"
                                                    class="sf-fill-all"
                                                    data-sf-fill="{{ $obligation->id }}"
                                                    data-sf-max="{{ number_format((float) $obligation->balance, 2, '.', '') }}"
                                                >Pedir tudo</button>
                                            </small>
                                        </label>
                                    </div>
                                @endif
                            @endunless
                        </article>
                    @endforeach
                </div>

                <div class="sf-filter-empty" id="sf-filter-empty" hidden>
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    <strong>Nenhum registro encontrado</strong>
                    <p>Tente outro nome, serviço ou mude o filtro.</p>
                    <button type="button" class="sf-chip" id="sf-filter-reset">Limpar filtros</button>
                </div>

                @unless($isOperator)
                    <div class="sf-form-actions">
                        <p>
                            Preencha somente os valores que deseja solicitar.
                        </p>

                        <button
                            id="financial-payout-submit"
                            class="sf-submit"
                            type="submit"
                        >
                            <i class="ph-fill ph-paper-plane-tilt"></i>
                            Solicitar valores
                        </button>
                    </div>
                @endunless
            @endif
        </form>

        @if(
            method_exists($obligations, 'hasPages')
            && $obligations->hasPages()
        )
            <div class="sf-pagination">
                {{ $obligations->links() }}
            </div>
        @endif
    </section>
</main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form =
        document.getElementById(
            'financial-payout-form'
        );

    const submitButton =
        document.getElementById(
            'financial-payout-submit'
        );

    if (!form) {
        return;
    }

    /*
     * Desktop e mobile exibem o mesmo conjunto de obrigações.
     * Para não enviar dois inputs com o mesmo name, os campos
     * mobile são espelhos visuais dos campos desktop.
     */
    const desktopInputs = [
        ...form.querySelectorAll(
            '.sf-table-wrap input[name^="amounts["]'
        ),
    ];

    const mobileInputs = [
        ...form.querySelectorAll(
            '.sf-mobile input[data-mobile-amount]'
        ),
    ];

    mobileInputs.forEach(mobileInput => {
        const obligationId =
            mobileInput.dataset.mobileAmount;

        const desktopInput =
            desktopInputs.find(input => {
                return input.name
                    === `amounts[${obligationId}]`;
            });

        if (!desktopInput) {
            return;
        }

        mobileInput.removeAttribute('name');

        mobileInput.addEventListener(
            'input',
            () => {
                desktopInput.value =
                    mobileInput.value;
            }
        );

        desktopInput.addEventListener(
            'input',
            () => {
                mobileInput.value =
                    desktopInput.value;
            }
        );
    });

    const originalButton = submitButton?.innerHTML;
    window.addEventListener('pageshow', event => {
        if (!event.persisted || !submitButton?.classList.contains('loading')) return;
        submitButton.classList.remove('loading');
        submitButton.disabled = false;
        submitButton.innerHTML = originalButton;
    });
    form.addEventListener(
        'submit',
        () => {
            if (!submitButton) {
                return;
            }

            submitButton.disabled = true;
            submitButton.classList.add(
                'loading'
            );

            submitButton.innerHTML = `
                <i class="ph-fill ph-spinner-gap"></i>
                Enviando…
            `;
        }
    );

    // Botão rápido "Pedir tudo"
    form.querySelectorAll('[data-sf-fill]').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.sfFill;
            const max = btn.dataset.sfMax;
            const desktopInput = form.querySelector(`.sf-table-wrap input[name="amounts[${id}]"]`);
            const mobileInput = form.querySelector(`.sf-mobile input[data-mobile-amount="${id}"]`);
            if (desktopInput) desktopInput.value = max;
            if (mobileInput) mobileInput.value = max;
            (mobileInput || desktopInput)?.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    // Busca e filtro instantâneo client-side
    const searchInput = document.getElementById('sf-search-input');
    const searchClear = document.getElementById('sf-search-clear');
    const filterButtons = [...document.querySelectorAll('[data-sf-filter]')];
    const items = [...form.querySelectorAll('[data-sf-item]')];
    const tableWrap = form.querySelector('.sf-table-wrap');
    const mobileWrap = form.querySelector('.sf-mobile');
    const filterEmpty = document.getElementById('sf-filter-empty');
    const filterReset = document.getElementById('sf-filter-reset');
    let activeFilter = 'all';

    const normalize = v => String(v ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();

    function applySfFilters() {
        const query = normalize(searchInput?.value);
        const terms = query ? query.split(/\s+/) : [];
        let tableMatches = 0;
        let mobileMatches = 0;

        items.forEach(item => {
            const text = normalize(item.dataset.sfSearch);
            const matchText = terms.every(term => text.includes(term));
            const matchStatus = activeFilter === 'all' || item.dataset.sfStatus === activeFilter;
            const visible = matchText && matchStatus;
            item.hidden = !visible;
            if (visible) {
                if (item.tagName === 'TR') tableMatches += 1;
                else mobileMatches += 1;
            }
        });

        filterButtons.forEach(btn => {
            const isActive = btn.dataset.sfFilter === activeFilter;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-pressed', String(isActive));
        });

        if (searchClear) searchClear.hidden = !searchInput?.value;
        const noResults = (terms.length > 0 || activeFilter !== 'all') && tableMatches === 0 && mobileMatches === 0;
        if (filterEmpty) filterEmpty.hidden = !noResults;
        if (tableWrap) tableWrap.hidden = noResults;
        if (mobileWrap) mobileWrap.hidden = noResults;
    }

    searchInput?.addEventListener('input', applySfFilters);
    searchClear?.addEventListener('click', () => { searchInput.value = ''; applySfFilters(); searchInput.focus(); });
    filterButtons.forEach(btn => btn.addEventListener('click', () => { activeFilter = btn.dataset.sfFilter; applySfFilters(); }));
    filterReset?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        activeFilter = 'all';
        applySfFilters();
    });
});
</script>
@endsection
