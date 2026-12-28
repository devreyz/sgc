@extends('layouts.campo')

@section('title', 'Prestação de contas')
@section('page-title', 'Prestação de contas de serviços')
@section('user-role', 'Workspace')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'reports',
        $tenantSlug
    );

    $fromLabel = filled($summary['from'] ?? null)
        ? \Carbon\Carbon::parse($summary['from'])->format('d/m/Y')
        : '—';

    $toLabel = filled($summary['to'] ?? null)
        ? \Carbon\Carbon::parse($summary['to'])->format('d/m/Y')
        : '—';

    $hasFilters =
        request()->filled('provider_id')
        || request()->filled('service_id')
        || request()->filled('asset_id');
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="reports-workspace">
    <header class="rp-header">
        <div class="rp-header-main">
            <span
                class="rp-header-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-file-text"></i>
            </span>

            <div class="rp-header-copy">
                <small>Serviços</small>

                <h1>Prestação de contas</h1>

                <p>
                    Veja quem pagou, quanto falta receber e quanto ainda falta pagar aos prestadores. Abra uma OS pelo número para corrigir dados ou valores.
                </p>
            </div>
        </div>

        <div class="rp-period">
            <span
                class="rp-period-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-calendar-dots"></i>
            </span>

            <span class="rp-period-copy">
                <small>Período atual</small>

                <strong>
                    {{ $fromLabel }} — {{ $toLabel }}
                </strong>
            </span>
        </div>
    </header>

    <section class="rp-filter-panel">
        <header class="rp-filter-head">
            <div class="rp-filter-title">
                <span
                    class="rp-filter-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-funnel"></i>
                </span>

                <span class="rp-filter-title-copy">
                    <strong>Filtros</strong>

                    <span>
                        Refine o período e os registros exibidos.
                    </span>
                </span>
            </div>

            @if($hasFilters)
                <a
                    class="rp-clear"
                    href="{{ request()->url() }}"
                    title="Limpar filtros"
                >
                    <i class="ph-duotone ph-x-circle"></i>
                    <span>Limpar</span>
                </a>
            @endif
        </header>

        <form
            class="rp-filter-form"
            method="get"
        >
            <div class="rp-field">
                <label for="report-from">
                    De
                </label>

                <input
                    class="rp-control"
                    id="report-from"
                    type="date"
                    name="from"
                    value="{{ $summary['from'] }}"
                >
            </div>

            <div class="rp-field">
                <label for="report-to">
                    Até
                </label>

                <input
                    class="rp-control"
                    id="report-to"
                    type="date"
                    name="to"
                    value="{{ $summary['to'] }}"
                >
            </div>

            <div class="rp-field">
                <label for="report-provider">
                    Prestador
                </label>

                <select
                    class="rp-control"
                    id="report-provider"
                    name="provider_id"
                >
                    <option value="">
                        Todos
                    </option>

                    @foreach($providers as $provider)
                        <option
                            value="{{ $provider->id }}"
                            @selected(
                                request('provider_id')
                                    == $provider->id
                            )
                        >
                            {{ $provider->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="rp-field">
                <label for="report-service">
                    Serviço
                </label>

                <select
                    class="rp-control"
                    id="report-service"
                    name="service_id"
                >
                    <option value="">
                        Todos
                    </option>

                    @foreach($services as $service)
                        <option
                            value="{{ $service->id }}"
                            @selected(
                                request('service_id')
                                    == $service->id
                            )
                        >
                            {{ $service->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="rp-field">
                <label for="report-asset">
                    Equipamento
                </label>

                <select
                    class="rp-control"
                    id="report-asset"
                    name="asset_id"
                >
                    <option value="">
                        Todos
                    </option>

                    @foreach($assets as $asset)
                        <option
                            value="{{ $asset->id }}"
                            @selected(
                                request('asset_id')
                                    == $asset->id
                            )
                        >
                            {{ $asset->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <label class="rp-field">Ordenar por<select name="sort"><option value="date">Data do serviço</option><option value="status" @selected(request('sort') === 'status')>Agrupar por situação</option></select></label>
            <details class="rp-field"><summary>Situações incluídas</summary><small>Sem seleção, inclui todas.</small>
            @foreach($summary['statuses'] as $status)<label><input type="checkbox" name="statuses[]" value="{{ $status }}" @checked(in_array($status, request('statuses', [])))> {{ $status }}</label>@endforeach</details>
            <details class="rp-field"><summary>Omitir ordens específicas</summary>
            @foreach($summary['choices'] as $id => $number)<label><input type="checkbox" name="exclude[]" value="{{ $id }}" @checked(in_array($id, request('exclude', [])))> {{ $number }}</label>@endforeach</details>
            <label class="rp-field">Dados do relatório
                <select class="rp-control" name="report_scope">
                    <option value="both" @selected($reportLayout->scope === 'both')>Cliente e prestador</option>
                    <option value="customer" @selected($reportLayout->scope === 'customer')>Somente cliente</option>
                    <option value="provider" @selected($reportLayout->scope === 'provider')>Somente prestador</option>
                </select>
            </label>
            <details class="rp-field rp-report-fields" @if($reportLayout->custom) open @endif>
                <summary>Escolher campos</summary>
                <label><input type="checkbox" name="custom_fields" value="1" @checked($reportLayout->custom)> Usar apenas os campos marcados</label>
                <small>Número e data da OS sempre aparecem. O lado escolhido acima define quais dados financeiros podem sair.</small>
                <div class="rp-checklist">
                    @foreach(\App\Services\Services\ServiceReportLayout::FIELDS as $key => $label)
                        <label><input type="checkbox" name="report_fields[]" value="{{ $key }}" @checked(!$reportLayout->custom || $reportLayout->has($key))> {{ $label }}</label>
                    @endforeach
                </div>
            </details>
            <div class="rp-filter-actions">
                <button
                    class="rp-button primary"
                    type="submit"
                >
                    <i class="ph-duotone ph-magnifying-glass"></i>
                    Gerar prestação
                </button>
            </div>
        </form>
    </section>

    <section class="rp-result">
        @if($summary['undated_count'] ?? 0)
            <p role="status">{{ $summary['undated_count'] }} ordem(ns) sem data ficaram fora do total por período.
                <a href="{{ route('services.management.index', ['tenant' => $tenantSlug, 'undated' => 1]) }}">Ver ordens sem data</a>
            </p>
        @endif
        <header class="rp-result-head">
            <div class="rp-result-title">
                <span
                    class="rp-result-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-clipboard-text"></i>
                </span>

                <span class="rp-result-title-copy">
                    <strong>Resultado</strong>

                    <span>
                        Período de {{ $fromLabel }} a {{ $toLabel }}.
                    </span>
                </span>
            </div>

            <div class="rp-result-actions">
                <form
                    method="post"
                    action="{{ route(
                        'services.management.reports.document',
                        $tenantSlug
                    ) }}"
                >
                    @csrf
                    <input type="hidden" name="report_scope" value="{{ $reportLayout->scope }}">
                    @if($reportLayout->custom)
                        <input type="hidden" name="custom_fields" value="1">
                        @foreach($reportLayout->fields as $key)<input type="hidden" name="report_fields[]" value="{{ $key }}">@endforeach
                    @endif

                    <input type="hidden" name="sort" value="{{ request('sort','date') }}">
                    @foreach(['statuses','exclude'] as $filter) @foreach(request($filter, []) as $value)<input type="hidden" name="{{ $filter }}[]" value="{{ $value }}">@endforeach @endforeach
                    <input
                        type="hidden"
                        name="from"
                        value="{{ $summary['from'] }}"
                    >

                    <input
                        type="hidden"
                        name="to"
                        value="{{ $summary['to'] }}"
                    >

                    <input
                        type="hidden"
                        name="provider_id"
                        value="{{ request('provider_id') }}"
                    >

                    <input
                        type="hidden"
                        name="service_id"
                        value="{{ request('service_id') }}"
                    >

                    <input
                        type="hidden"
                        name="asset_id"
                        value="{{ request('asset_id') }}"
                    >

                    <button
                        class="rp-button pdf"
                        type="submit"
                        title="Baixar PDF detalhado"
                    >
                        <i class="ph-duotone ph-file-pdf"></i>
                        <span>Prestação de contas em PDF</span>
                    </button>
                    <button class="rp-button pdf" type="submit" name="report_type" value="conference"><i class="ph-duotone ph-table" aria-hidden="true"></i><span>Conferência · A4 paisagem</span></button>
                </form>
            </div>
        </header>

        <div class="rp-result-body">
            @include('services._accountability')
        </div>
    </section>
    @if($reportLayout->complete())
    <section class="rp-result" aria-labelledby="deleted-orders-title">
        <div class="rp-result-body">
            <h2 id="deleted-orders-title">Registro de exclusões</h2>
            <p>Ordens excluídas no período selecionado. O registro fica disponível para conferência nesta tela. Os totais, notas e PDFs consideram as ordens válidas.</p>
            @if($deletedOrders->isNotEmpty())
                <div style="overflow-x: auto" role="region" tabindex="0" aria-labelledby="deleted-orders-title">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Ordem</th>
                                <th scope="col">Beneficiário</th>
                                <th scope="col">Excluída em</th>
                                <th scope="col">Motivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($deletedOrders as $order)
                                <tr>
                                    <th scope="row">{{ $order->number }}</th>
                                    <td>{{ data_get($order->beneficiary_snapshot, 'name') ?: 'Não informado' }}</td>
                                    <td><time datetime="{{ $order->deleted_at->toIso8601String() }}">{{ $order->deleted_at->format('d/m/Y H:i') }}</time></td>
                                    <td style="overflow-wrap: anywhere">{{ $order->cancellation_reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $deletedOrders->fragment('deleted-orders-title')->links() }}
            @else
                <p>Nenhuma exclusão encontrada com os filtros selecionados.</p>
            @endif
        </div>
    </section>
    @endif
</main>
</div>
@endsection
