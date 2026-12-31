@extends('layouts.campo')

@section('title', 'Solicitação #'.$buyerRequest->id)
@section('page-title', 'Solicitação #'.$buyerRequest->id)
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
    $reqQty = (float) ($summary['requested'] ?? 0);
    $distQty = (float) ($summary['distributed'] ?? 0);
    $fulfilledPct = isset($summary['progress_percent'])
        ? (int) $summary['progress_percent']
        : ($reqQty > 0 ? min(100, (int) round(($distQty / $reqQty) * 100)) : 0);
    $hasWorkflowColumn = \Illuminate\Support\Facades\Schema::hasColumn('buyer_requests', 'workflow_status');

    $itemsCollection = collect($summary['items'] ?? []);
    $distinctUnitIds = $itemsCollection->map(fn ($row) => $row['customer']?->id)->filter()->unique();
    $isGroupedMulti = !$buyerRequest->customer_id && $distinctUnitIds->isEmpty();
    $isIndividualMulti = $distinctUnitIds->count() > 1;
    $modeLabel = $isGroupedMulti
        ? 'Pedido agrupado'
        : ($isIndividualMulti ? 'Individual por unidade ('.$distinctUnitIds->count().')' : 'Unidade única');
    $modeTone = $isGroupedMulti ? 'emerald' : ($isIndividualMulti ? 'info' : 'neutral');

    $groupedByUnit = $itemsCollection->groupBy(fn ($row) => $row['customer']?->id ?: 0);
@endphp

@include('buyer._campo')

@section('content')
<main class="cx-page buyer-page">
    <x-campo.hero
        :back-url="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $buyerRequest->salesProject])"
        :back-label="$buyerRequest->salesProject?->title ?: 'Projeto'"
        :title="'Solicitação #'.$buyerRequest->id"
        :subtitle="($buyerRequest->customer?->trade_name ?: ($buyerRequest->customer?->name ?: ($isGroupedMulti ? 'Consolidado para múltiplas unidades' : 'Múltiplas unidades'))).' · Criada em '.$buyerRequest->created_at?->format('d/m/Y H:i')"
    >
        <x-slot:side>
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
                <x-campo.pill :tone="$modeTone" lg>{{ $modeLabel }}</x-campo.pill>
                <x-campo.pill :tone="$buyerRequest->statusTone()" dot lg>{{ $buyerRequest->statusLabel() }}</x-campo.pill>
                @if($hasWorkflowColumn)
                    <x-campo.pill :tone="$buyerRequest->workflowTone()" lg>{{ $buyerRequest->workflowLabel() }}</x-campo.pill>
                @endif
            </div>
        </x-slot:side>
        @if($reqQty > 0)
            <div class="cx-hero-progress">
                <div class="cx-hero-progress-meta">
                    <span>Atendimento das quantidades solicitadas</span>
                    <strong>{{ $fulfilledPct }}% atendido</strong>
                </div>
                <div class="cx-hero-progress-track">
                    <span class="cx-hero-progress-fill" style="width:{{ $fulfilledPct }}%"></span>
                </div>
            </div>
        @endif
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Solicitado" :value="number_format($summary['requested'], 3, ',', '.')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Distribuído" :value="number_format($summary['distributed'], 3, ',', '.')" icon="truck" tone="success" />
        <x-campo.stat label="Pendente" :value="number_format($summary['pending'], 3, ',', '.')" icon="clock" tone="warning" />
        <x-campo.stat label="Valor atendido" :value="'R$ '.number_format((float) $summary['total_value'], 2, ',', '.')" icon="currency-circle-dollar" tone="emerald" />
    </x-campo.stat-strip>

    @if(!empty($buyerRequest->handled_notes))
        <div class="cx-alert cx-tone-info" role="note" style="align-items:flex-start">
            <i class="ph-duotone ph-chat-circle-text" aria-hidden="true" style="font-size:1.15rem;margin-top:.1rem"></i>
            <div>
                <strong style="display:block;font-size:.82rem;margin-bottom:.15rem">Retorno da organização</strong>
                <span style="font-size:.85rem">{!! nl2br(e($buyerRequest->handled_notes)) !!}</span>
            </div>
        </div>
    @endif

    @if($isIndividualMulti)
        <x-campo.card :title="'Itens por unidade ('.$distinctUnitIds->count().' unidades)'" subtitle="Cada unidade exibe suas quantidades solicitadas e atendidas." icon="buildings" tone="emerald">
            <div class="bp-unit-list">
                @foreach($groupedByUnit as $unitItems)
                    @php
                        $unitModel = $unitItems->first()['customer'] ?? null;
                        $unitName = $unitModel?->trade_name ?: ($unitModel?->name ?: 'Unidade agrupada');
                        $unitTotalVal = (float) $unitItems->sum('total_value');
                    @endphp
                    <details class="bp-unit-card" open>
                        <summary>
                            <div class="min-w-0">
                                <strong style="display:block;font-size:.94rem">{{ $unitName }}</strong>
                                <small style="color:var(--bp-muted);font-size:.76rem">{{ $unitItems->count() }} item(ns)</small>
                            </div>
                            <strong style="font-size:1rem;font-variant-numeric:tabular-nums;color:var(--bp-primary)">R$ {{ number_format($unitTotalVal, 2, ',', '.') }}</strong>
                        </summary>
                        <div class="bp-unit-body">
                            <div class="cx-desktop-table">
                                <div class="bp-table-wrap">
                                    <table class="bp-table">
                                        <thead><tr><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Pendente</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th></tr></thead>
                                        <tbody>
                                        @foreach($unitItems as $row)
                                            <tr>
                                                <td><span class="bp-inline-product"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
                                                <td class="bp-num">{{ number_format($row['requested_quantity'], 3, ',', '.') }}</td>
                                                <td class="bp-num">{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</td>
                                                <td class="bp-num">{{ number_format($row['pending_quantity'], 3, ',', '.') }}</td>
                                                <td class="bp-num">{{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</td>
                                                <td class="bp-num">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="cx-mobile-cards">
                                @foreach($unitItems as $row)
                                    <article class="cx-mcard" style="background:var(--cx-surface)">
                                        <div class="cx-mcard-head">
                                            <div class="bp-inline-product min-w-0">
                                                <x-campo-product-icon :name="$row['product']?->name" :size="26" />
                                                <div class="min-w-0">
                                                    <strong>{{ $row['product']?->name }}</strong>
                                                    <small>{{ $row['product']?->unit ?: 'un' }}</small>
                                                </div>
                                            </div>
                                            <span class="cx-row-value">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</span>
                                        </div>
                                        <div class="cx-mcard-meta">
                                            <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                                            <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                                            <span>Pend.: {{ number_format($row['pending_quantity'], 3, ',', '.') }}</span>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    </details>
                @endforeach
            </div>
            @if($buyerRequest->notes)
                <div class="bp-note-box">
                    <strong>Observações:</strong> {!! nl2br(e($buyerRequest->notes)) !!}
                </div>
            @endif
        </x-campo.card>
    @else
        <x-campo.card :title="'Itens solicitados ('.count($summary['items']).')'" subtitle="Acompanhe o atendimento por produto." icon="package" tone="emerald">
            <div class="cx-desktop-table">
                <div class="bp-table-wrap">
                    <table class="bp-table">
                        <thead><tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Pendente</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th></tr></thead>
                        <tbody>
                        @foreach($summary['items'] as $row)
                            <tr>
                                <td>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas (agrupado)' : '—')) }}</td>
                                <td><span class="bp-inline-product"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
                                <td class="bp-num">{{ number_format($row['requested_quantity'], 3, ',', '.') }}</td>
                                <td class="bp-num">{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</td>
                                <td class="bp-num">{{ number_format($row['pending_quantity'], 3, ',', '.') }}</td>
                                <td class="bp-num">{{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</td>
                                <td class="bp-num">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="cx-mobile-cards">
                @foreach($summary['items'] as $row)
                    <article class="cx-mcard">
                        <div class="cx-mcard-head">
                            <div class="bp-inline-product min-w-0">
                                <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                                <div class="min-w-0">
                                    <strong>{{ $row['product']?->name }}</strong>
                                    <small>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas (agrupado)' : '—')) }}</small>
                                </div>
                            </div>
                            <span class="cx-row-value">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</span>
                        </div>
                        <div class="cx-mcard-meta">
                            <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                            <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                            <span>Pend.: {{ number_format($row['pending_quantity'], 3, ',', '.') }}</span>
                            @if((float) $row['exceeded_quantity'] > 0)
                                <span>Exc.: {{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            @if($buyerRequest->notes)
                <div class="bp-note-box">
                    <strong>Observações:</strong> {!! nl2br(e($buyerRequest->notes)) !!}
                </div>
            @endif
        </x-campo.card>
    @endif
</main>
@endsection
