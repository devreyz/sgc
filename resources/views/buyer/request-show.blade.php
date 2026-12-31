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
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;max-width:100%">
                <x-campo.pill :tone="$modeTone">{{ $modeLabel }}</x-campo.pill>
                <x-campo.pill :tone="$buyerRequest->statusTone()" dot>{{ $buyerRequest->statusLabel() }}</x-campo.pill>
                @if($hasWorkflowColumn)
                    <x-campo.pill :tone="$buyerRequest->workflowTone()">{{ $buyerRequest->workflowLabel() }}</x-campo.pill>
                @endif
            </div>
        </x-slot:side>
        @if(!in_array($buyerRequest->status, [\App\Models\BuyerRequest::STATUS_CANCELLED, \App\Models\BuyerRequest::STATUS_FULFILLED], true))
            <x-slot:actions>
                <button type="button" class="cx-btn cx-btn--ghost" data-campo-modal-open="buyer-cancel-request-modal" style="color:#fecaca;border-color:rgba(254,202,202,.35)">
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
        <div class="cx-alert cx-tone-danger" role="status" style="align-items:flex-start">
            <i class="ph-duotone ph-x-circle" aria-hidden="true" style="font-size:1.15rem;margin-top:.1rem"></i>
            <div>
                <strong style="display:block;font-size:.84rem;margin-bottom:.12rem">Pedido cancelado</strong>
                <span style="font-size:.83rem">{{ $buyerRequest->cancellation_reason ?: 'Cancelado pela organização compradora.' }}</span>
            </div>
        </div>
    @endif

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
                                        <div class="cx-mcard-head" style="align-items:flex-start">
                                            <div class="bp-inline-product min-w-0">
                                                <x-campo-product-icon :name="$row['product']?->name" :size="30" />
                                                <div class="min-w-0">
                                                    <strong style="font-size:.96rem">{{ $row['product']?->name }}</strong>
                                                    <small style="color:var(--bp-muted)">Unit.: R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</small>
                                                </div>
                                            </div>
                                            <div style="text-align:right;flex:0 0 auto">
                                                <strong style="display:block;font-size:1.15rem;font-weight:850;color:var(--bp-primary);font-variant-numeric:tabular-nums;line-height:1.1">{{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $row['product']?->unit ?: 'un' }}</strong>
                                                <small style="font-size:.68rem;color:var(--bp-muted);text-transform:uppercase;letter-spacing:.04em">Solicitado</small>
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
                        <div class="cx-mcard-head" style="align-items:flex-start">
                            <div class="bp-inline-product min-w-0">
                                <x-campo-product-icon :name="$row['product']?->name" :size="32" />
                                <div class="min-w-0">
                                    <strong style="font-size:.98rem">{{ $row['product']?->name }}</strong>
                                    <small>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas (agrupado)' : '—')) }} · R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}/{{ $row['product']?->unit ?: 'un' }}</small>
                                </div>
                            </div>
                            <div style="text-align:right;flex:0 0 auto">
                                <strong style="display:block;font-size:1.2rem;font-weight:850;color:var(--bp-primary);font-variant-numeric:tabular-nums;line-height:1.1">{{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $row['product']?->unit ?: 'un' }}</strong>
                                <small style="font-size:.68rem;color:var(--bp-muted);text-transform:uppercase;letter-spacing:.04em">Solicitado</small>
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
            <form id="buyer-cancel-request-form" method="post" action="{{ route('buyer.requests.cancel', ['tenant' => $tenantSlug, 'buyerRequest' => $buyerRequest->id]) }}" style="display:grid;gap:.8rem">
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
