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
            <div class="flex flex-wrap gap-2 items-center max-w-full">
                <x-campo.pill :tone="$modeTone">{{ $modeLabel }}</x-campo.pill>
                <x-campo.pill :tone="$buyerRequest->statusTone()" dot>{{ $buyerRequest->statusLabel() }}</x-campo.pill>
                @if($hasWorkflowColumn)
                    <x-campo.pill :tone="$buyerRequest->workflowTone()">{{ $buyerRequest->workflowLabel() }}</x-campo.pill>
                @endif
            </div>
        </x-slot:side>
        @if(!in_array($buyerRequest->status, [\App\Models\BuyerRequest::STATUS_CANCELLED, \App\Models\BuyerRequest::STATUS_FULFILLED], true))
            <x-slot:actions>
                <button type="button" class="cx-btn cx-btn--ghost cx-btn--danger" data-campo-modal-open="buyer-cancel-request-modal">
                    <i class="ph ph-x-circle" aria-hidden="true"></i>
                    <span>Cancelar pedido</span>
                </button>
            </x-slot:actions>
        @endif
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

    @if($buyerRequest->status === \App\Models\BuyerRequest::STATUS_CANCELLED)
        <div class="cx-alert cx-tone-danger items-start" role="status">
            <i class="ph-duotone ph-x-circle text-lg mt-0.5" aria-hidden="true"></i>
            <div>
                <strong class="block text-sm mb-0.5">Pedido cancelado</strong>
                <span class="text-sm">{{ $buyerRequest->cancellation_reason ?: 'Cancelado pela organização compradora.' }}</span>
            </div>
        </div>
    @endif

    @if(!empty($buyerRequest->handled_notes))
        <div class="cx-alert cx-tone-info items-start" role="note">
            <i class="ph-duotone ph-chat-circle-text text-lg mt-0.5" aria-hidden="true"></i>
            <div>
                <strong class="block text-sm mb-0.5">Retorno da organização</strong>
                <span class="text-sm">{!! nl2br(e($buyerRequest->handled_notes)) !!}</span>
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
                                <strong class="block text-sm">{{ $unitName }}</strong>
                                <small class="text-xs text-ui-secondary">{{ $unitItems->count() }} item(ns)</small>
                            </div>
                            <strong class="text-base tabular-nums text-ui-primary">R$ {{ number_format($unitTotalVal, 2, ',', '.') }}</strong>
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
                                    <article class="cx-mcard bg-ui-surface">
                                        <div class="cx-mcard-head items-start">
                                            <div class="bp-inline-product min-w-0">
                                                <x-campo-product-icon :name="$row['product']?->name" :size="30" />
                                                <div class="min-w-0">
                                                    <strong class="text-base">{{ $row['product']?->name }}</strong>
                                                    <small class="text-ui-secondary">Unit.: R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</small>
                                                </div>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <strong class="block text-xl font-extrabold text-ui-primary tabular-nums leading-tight">{{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $row['product']?->unit ?: 'un' }}</strong>
                                                <small class="text-xs uppercase tracking-wide text-ui-secondary">Solicitado</small>
                                            </div>
                                        </div>
                                        <div class="cx-mcard-meta">
                                            <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                                            <span>Pend.: <strong>{{ number_format($row['pending_quantity'], 3, ',', '.') }}</strong></span>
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
                        <div class="cx-mcard-head items-start">
                            <div class="bp-inline-product min-w-0">
                                <x-campo-product-icon :name="$row['product']?->name" :size="32" />
                                <div class="min-w-0">
                                    <strong class="text-base">{{ $row['product']?->name }}</strong>
                                    <small>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas (agrupado)' : '—')) }} · R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}/{{ $row['product']?->unit ?: 'un' }}</small>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <strong class="block text-xl font-extrabold text-ui-primary tabular-nums leading-tight">{{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $row['product']?->unit ?: 'un' }}</strong>
                                <small class="text-xs uppercase tracking-wide text-ui-secondary">Solicitado</small>
                            </div>
                        </div>
                        <div class="cx-mcard-meta">
                            <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                            <span>Pend.: <strong>{{ number_format($row['pending_quantity'], 3, ',', '.') }}</strong></span>
                            @if((float) $row['exceeded_quantity'] > 0)
                                <span>Exc.: <strong>{{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</strong></span>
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

    @if(!in_array($buyerRequest->status, [\App\Models\BuyerRequest::STATUS_CANCELLED, \App\Models\BuyerRequest::STATUS_FULFILLED], true))
        <x-campo-modal
            id="buyer-cancel-request-modal"
            :title="'Cancelar solicitação #'.$buyerRequest->id"
            subtitle="A equipe de entregas e os administradores serão notificados."
            icon="ph-x-circle"
            variant="sheet"
            size="sm"
        >
            <form id="buyer-cancel-request-form" method="post" action="{{ route('buyer.requests.cancel', ['tenant' => $tenantSlug, 'buyerRequest' => $buyerRequest->id]) }}" class="grid gap-3">
                @csrf
                <label class="cx-field">
                    <span>Motivo do cancelamento (opcional)</span>
                    <textarea class="cx-input" name="cancellation_reason" rows="3" maxlength="1000" placeholder="Ex.: Pedido enviado em duplicidade ou ajuste no cardápio..."></textarea>
                </label>
            </form>
            <x-slot:footer>
                <button type="button" class="campo-modal-btn" data-campo-modal-close>Voltar</button>
                <button type="submit" form="buyer-cancel-request-form" class="campo-modal-btn is-danger">Confirmar cancelamento</button>
            </x-slot:footer>
        </x-campo-modal>
    @endif
</main>
@endsection
