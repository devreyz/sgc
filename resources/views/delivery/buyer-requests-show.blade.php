@extends('layouts.campo')

@section('title', 'Solicitação #'.$record->id)
@section('page-title', 'Solicitação #'.$record->id)
@section('user-role', 'Entregas')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('delivery', 'requests', $tenant->slug);
    $reqQty = (float) ($summary['requested'] ?? 0);
    $distQty = (float) ($summary['distributed'] ?? 0);
    $fulfilledPct = (int) ($summary['progress_percent'] ?? 0);
    $itemsCollection = collect($summary['items'] ?? []);
    $distinctUnitIds = $itemsCollection->map(fn ($row) => $row['customer']?->id)->filter()->unique();
    $isGroupedMulti = !$record->customer_id && $distinctUnitIds->isEmpty();
    $registerUrl = route('delivery.register', [
        'tenant' => $tenant->slug,
        'project' => $record->sales_project_id,
        'buyer_request' => $record->id,
    ]);
    $projectDeliveriesUrl = route('delivery.projects.deliveries', [
        'tenant' => $tenant->slug,
        'project' => $record->sales_project_id,
    ]);
@endphp

@section('content')
<main class="cx-page">
    <x-campo.hero
        :back-url="route('delivery.buyer-requests.index', ['tenant' => $tenant->slug])"
        back-label="Todas as solicitações"
        :title="'Solicitação #'.$record->id"
        :subtitle="($record->organization?->name ?: 'Organização').' · '.$record->salesProject?->title.' · Enviada em '.$record->created_at?->format('d/m/Y H:i')"
    >
        <x-slot:side>
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
                <x-campo.pill :tone="$record->workflowTone()" dot lg>{{ $record->workflowLabel() }}</x-campo.pill>
                <x-campo.pill :tone="$record->statusTone()" lg>{{ $record->statusLabel() }}</x-campo.pill>
            </div>
        </x-slot:side>
        <x-slot:actions>
            <a href="{{ $registerUrl }}" class="cx-btn cx-btn--lime">
                <i class="ph ph-package" aria-hidden="true"></i>
                <span>Registrar entrega</span>
            </a>
            <a href="{{ $projectDeliveriesUrl }}" class="cx-btn cx-btn--ghost">
                <i class="ph ph-list-checks" aria-hidden="true"></i>
                <span>Entregas do projeto</span>
            </a>
        </x-slot:actions>
        @if($reqQty > 0)
            <div class="cx-hero-progress">
                <div class="cx-hero-progress-meta">
                    <span>Atendimento a partir da data desta solicitação</span>
                    <strong>{{ $fulfilledPct }}% atendido</strong>
                </div>
                <div class="cx-hero-progress-track">
                    <span class="cx-hero-progress-fill" style="width:{{ $fulfilledPct }}%"></span>
                </div>
            </div>
        @endif
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Solicitado" :value="number_format($reqQty, 3, ',', '.')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Distribuído (pós-pedido)" :value="number_format($distQty, 3, ',', '.')" icon="truck" tone="success" />
        <x-campo.stat label="Pendente" :value="number_format((float) ($summary['pending'] ?? 0), 3, ',', '.')" icon="clock" tone="warning" />
        <x-campo.stat label="Valor atendido" :value="'R$ '.number_format((float) ($summary['total_value'] ?? 0), 2, ',', '.')" icon="currency-circle-dollar" tone="emerald" />
    </x-campo.stat-strip>

    <div class="cx-grid-2" style="align-items:start">
        <x-campo.card title="Encaminhar ao registrador de entregas" subtitle="Notifica o registrador responsável e atualiza a organização compradora." icon="paper-plane-tilt" tone="emerald">
            <form method="post" action="{{ route('delivery.buyer-requests.forward', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" style="display:grid;gap:.85rem">
                @csrf
                <label class="cx-field">
                    <span>Responsável pelo atendimento</span>
                    <select class="cx-select" name="assigned_to">
                        <option value="">Toda a equipe de registradores</option>
                        @foreach($registrars as $reg)
                            <option value="{{ $reg['id'] }}" @selected((int) ($record->assigned_to ?? 0) === $reg['id'])>
                                {{ $reg['name'] }} ({{ $reg['role_label'] }})
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="cx-field">
                    <span>Orientações / observação (opcional)</span>
                    <textarea class="cx-input" name="handled_notes" rows="3" placeholder="Ex.: Priorizar entrega na quarta-feira pela manhã...">{{ old('handled_notes', $record->handled_notes) }}</textarea>
                </label>
                @if($hasWorkflowColumn && $record->forwarded_at)
                    <p style="margin:0;font-size:.78rem;color:var(--cx-text-soft)">
                        Último encaminhamento: {{ $record->forwarded_at->format('d/m/Y H:i') }}
                        @if($record->forwarder) por {{ $record->forwarder->name }}@endif
                        @if($record->assignee) para {{ $record->assignee->name }}@endif.
                    </p>
                @endif
                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                        <span>Encaminhar e notificar</span>
                    </button>
                </div>
            </form>
        </x-campo.card>

        <x-campo.card title="Atualizar etapa e resposta" subtitle="Informe o andamento para a organização compradora." icon="check-square-offset" tone="info">
            <form method="post" action="{{ route('delivery.buyer-requests.workflow', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" style="display:grid;gap:.85rem">
                @csrf
                <label class="cx-field">
                    <span>Etapa operacional</span>
                    <select class="cx-select" name="workflow_status">
                        <option value="pending" @selected(($record->workflow_status ?: 'pending') === 'pending')>Aguardando triagem</option>
                        <option value="forwarded" @selected($record->workflow_status === 'forwarded')>Encaminhada ao registrador</option>
                        <option value="in_progress" @selected($record->workflow_status === 'in_progress')>Em atendimento</option>
                        <option value="completed" @selected($record->workflow_status === 'completed')>Concluída</option>
                        <option value="cancelled" @selected($record->workflow_status === 'cancelled')>Cancelada</option>
                    </select>
                </label>
                <label class="cx-field">
                    <span>Mensagem para o comprador (opcional)</span>
                    <textarea class="cx-input" name="handled_notes" rows="3" placeholder="Ex.: Pedido separado, previsão de entrega amanhã.">{{ old('handled_notes', $record->handled_notes) }}</textarea>
                </label>
                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <i class="ph ph-floppy-disk" aria-hidden="true"></i>
                        <span>Salvar andamento</span>
                    </button>
                </div>
            </form>
        </x-campo.card>
    </div>

    <x-campo.card :title="'Itens solicitados ('.$itemsCollection->count().')'" :subtitle="$isGroupedMulti ? 'Pedido consolidado para múltiplas unidades.' : 'Quantidades contabilizadas somente a partir da data desta solicitação.'" icon="package" tone="emerald">
        <div class="cx-desktop-table">
            <div style="overflow-x:auto">
                <table class="cx-table">
                    <thead>
                        <tr>
                            <th>Unidade</th>
                            <th>Produto</th>
                            <th style="text-align:right">Solicitado</th>
                            <th style="text-align:right">Distribuído</th>
                            <th style="text-align:right">Pendente</th>
                            <th style="text-align:right">Unitário</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($itemsCollection as $row)
                            <tr>
                                <td>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas (agrupado)' : '—')) }}</td>
                                <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $row['product']?->unit }}</td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums"><strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($row['pending_quantity'], 3, ',', '.') }}</td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="cx-mobile-cards">
            @foreach($itemsCollection as $row)
                <article class="cx-mcard">
                    <div class="cx-mcard-head">
                        <div style="display:flex;align-items:center;gap:.5rem;min-width:0">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div style="min-width:0">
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
                    </div>
                </article>
            @endforeach
        </div>
        @if($record->notes)
            <div class="cx-alert cx-tone-neutral" style="margin-top:.85rem">
                <div>
                    <strong style="display:block;font-size:.82rem;margin-bottom:.15rem">Observações do comprador</strong>
                    <span style="font-size:.85rem">{!! nl2br(e($record->notes)) !!}</span>
                </div>
            </div>
        @endif
    </x-campo.card>

    @if($recentDistributions->isNotEmpty())
        <x-campo.card :title="'Distribuições após esta solicitação ('.$recentDistributions->count().')'" subtitle="Somente entregas registradas a partir do envio deste pedido." icon="truck" tone="info">
            <div style="display:grid;gap:.5rem">
                @foreach($recentDistributions as $dist)
                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;padding:.65rem .8rem;border:1px solid var(--cx-border);border-radius:12px;background:var(--cx-surface)">
                        <div style="font-size:.85rem">
                            <strong>{{ $dist->product?->name }}</strong> · {{ $dist->customer?->trade_name ?: $dist->customer?->name }}
                            <div style="font-size:.76rem;color:var(--cx-text-soft)">{{ $dist->delivery_date?->format('d/m/Y') }} · Registrada em {{ $dist->created_at?->format('d/m/Y H:i') }}</div>
                        </div>
                        <strong style="font-variant-numeric:tabular-nums">{{ number_format((float) $dist->quantity, 3, ',', '.') }} {{ $dist->product?->unit }}</strong>
                    </div>
                @endforeach
            </div>
        </x-campo.card>
    @endif
</main>
@endsection
