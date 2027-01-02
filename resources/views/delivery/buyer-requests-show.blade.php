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
    $isCancelled = $record->status === \App\Models\BuyerRequest::STATUS_CANCELLED;
    $hasOpenForMembers = \Illuminate\Support\Facades\Schema::hasColumn('buyer_requests', 'open_for_members');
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
            <div class="flex flex-wrap gap-2 items-center">
                <x-campo.pill :tone="$record->workflowTone()" dot>{{ $record->workflowLabel() }}</x-campo.pill>
                <x-campo.pill :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-campo.pill>
                @if($hasOpenForMembers && $record->open_for_members)
                    <x-campo.pill tone="emerald">Aberta aos membros</x-campo.pill>
                @endif
            </div>
        </x-slot:side>
        <x-slot:actions>
            @if(!$isCancelled)
                <a href="{{ $registerUrl }}" class="cx-btn cx-btn--lime">
                    <i class="ph ph-package" aria-hidden="true"></i>
                    <span>Registrar entrega</span>
                </a>
            @endif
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

    @if($isCancelled)
        <div class="cx-alert cx-tone-danger" role="status">
            <i class="ph-duotone ph-x-circle" aria-hidden="true"></i>
            <div>
                <strong>Solicitação cancelada</strong>
                <div class="text-sm">{{ $record->cancellation_reason ?: 'Cancelada pela organização compradora.' }}</div>
            </div>
        </div>
    @endif

    <x-campo.stat-strip>
        <x-campo.stat label="Solicitado" :value="number_format($reqQty, 3, ',', '.')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Distribuído (pós-pedido)" :value="number_format($distQty, 3, ',', '.')" icon="truck" tone="success" />
        <x-campo.stat label="Pendente" :value="number_format((float) ($summary['pending'] ?? 0), 3, ',', '.')" icon="clock" tone="warning" />
        <x-campo.stat label="Valor atendido" :value="'R$ '.number_format((float) ($summary['total_value'] ?? 0), 2, ',', '.')" icon="currency-circle-dollar" tone="emerald" />
    </x-campo.stat-strip>

    @if($hasOpenForMembers && !$isCancelled)
        <x-campo.card title="Divulgação opcional aos produtores" subtitle="Permita que produtores ativos do projeto reservem quantidades voluntariamente ou negociem a divisão entre si." icon="handshake" tone="emerald">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm text-ui-secondary max-w-xl">
                    @if($record->open_for_members)
                        <strong class="cx-text-success">Aberta para reservas.</strong> Os produtores elegíveis do projeto podem solicitar parte da quantidade ou aderir ao saldo livre (sempre mediante sua aprovação).
                    @else
                        Ative se quiser que os produtores vejam este pedido no Portal do Membro e indiquem quanto conseguem entregar.
                    @endif
                </div>
                <form method="post" action="{{ route('delivery.buyer-requests.toggle-members', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}">
                    @csrf
                    <button type="submit" class="cx-btn {{ $record->open_for_members ? '' : 'cx-btn--primary' }}">
                        <i class="ph {{ $record->open_for_members ? 'ph-lock-simple' : 'ph-megaphone' }}" aria-hidden="true"></i>
                        <span>{{ $record->open_for_members ? 'Pausar reservas dos membros' : 'Abrir e notificar produtores' }}</span>
                    </button>
                </form>
            </div>
        </x-campo.card>
    @endif

    <x-campo.card :title="'Itens solicitados e repartição ('.$itemsCollection->count().')'" :subtitle="$isGroupedMulti ? 'Reparta as quantidades entre produtores ou confirme a entrega e distribuição direto aqui.' : 'Quantidades contabilizadas somente a partir da data desta solicitação.'" icon="package" tone="emerald">
        <div class="grid gap-3">
            @foreach($itemsCollection as $row)
                @php
                    $item = $row['item'];
                    $unit = $row['product']?->unit ?: 'un';
                    $allocations = $hasAllocationsTable ? $item->allocations->whereNotIn('status', ['cancelled', 'rejected']) : collect();
                    $reservedQty = (float) $allocations->whereIn('status', ['pending', 'approved'])->sum('quantity');
                    $freeToAssign = max(0, (float) $row['pending_quantity'] - $reservedQty);
                    $defaultCustomerId = $row['customer']?->id ?: ($organizationCustomers->first()?->id ?? 0);
                @endphp
                <article class="cx-request-card">
                    <div class="flex flex-wrap justify-between gap-3 items-start">
                        <div class="flex items-center gap-2 min-w-0 flex-1">
                            <x-campo-product-icon :name="$row['product']?->name" :size="36" />
                            <div class="min-w-0">
                                <strong class="block text-base text-ui-text">{{ $row['product']?->name }}</strong>
                                <small class="text-xs text-ui-secondary">
                                    {{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas as unidades (agrupado)' : '—')) }}
                                    · Unit.: R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}
                                </small>
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <strong class="block text-xl font-extrabold text-ui-primary tabular-nums leading-tight">
                                {{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $unit }}
                            </strong>
                            <small class="text-xs uppercase tracking-wide text-ui-secondary">Solicitado</small>
                        </div>
                    </div>

                    <div class="cx-request-metrics">
                        <div class="cx-request-metric">
                            <small class="block text-xs text-ui-secondary">Pendente</small>
                            <strong class="tabular-nums {{ $row['pending_quantity'] > 0 ? 'cx-text-warning' : 'cx-text-success' }}">{{ number_format($row['pending_quantity'], 3, ',', '.') }} {{ $unit }}</strong>
                        </div>
                        <div class="cx-request-metric">
                            <small class="block text-xs text-ui-secondary">Distribuído</small>
                            <strong class="text-base tabular-nums">{{ number_format($row['distributed_quantity'], 3, ',', '.') }} {{ $unit }}</strong>
                        </div>
                        @if($hasAllocationsTable)
                            <div class="cx-request-metric">
                                <small class="block text-xs text-ui-secondary">Reservado</small>
                                <strong class="text-base tabular-nums">{{ number_format($reservedQty, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                            <div class="cx-request-metric">
                                <small class="block text-xs text-ui-secondary">Livre p/ repartir</small>
                                <strong class="text-base tabular-nums">{{ number_format($freeToAssign, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                        @endif
                    </div>

                    @if($hasAllocationsTable && $allocations->isNotEmpty())
                        <div class="grid gap-2">
                            <small class="font-bold text-xs text-ui-secondary uppercase tracking-wide">Cotas e reservas deste produto</small>
                            @foreach($allocations as $alloc)
                                <div class="cx-request-box">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <strong class="text-sm">{{ $alloc->associate?->display_name ?: 'Produtor' }}</strong>
                                            <span class="text-sm font-extrabold ml-1.5 tabular-nums">{{ number_format((float) $alloc->quantity, 3, ',', '.') }} {{ $unit }}</span>
                                            <small class="block text-xs text-ui-secondary">
                                                {{ $alloc->origin === 'member_claim' ? 'Reserva pelo Portal do Membro' : 'Atribuída pelo registrador' }}
                                                @if($alloc->notes) · {{ $alloc->notes }}@endif
                                            </small>
                                        </div>
                                        <x-campo.pill :tone="$alloc->statusTone()">{{ $alloc->statusLabel() }}</x-campo.pill>
                                    </div>
                                    @if(!$isCancelled && $alloc->status === 'pending')
                                        <form method="post" action="{{ route('delivery.buyer-requests.allocations.review', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id, 'allocation' => $alloc->id]) }}" class="flex flex-wrap gap-2 items-center">
                                            @csrf
                                            <input class="cx-input max-w-30" type="number" step="0.001" min="0.001" name="quantity" value="{{ (float) $alloc->quantity }}" aria-label="Quantidade">
                                            <button type="submit" name="decision" value="approved" class="cx-btn cx-btn--primary cx-btn--sm">Aprovar</button>
                                            <button type="submit" name="decision" value="rejected" class="cx-btn cx-btn--sm">Recusar</button>
                                        </form>
                                    @elseif(!$isCancelled && $alloc->status === 'approved' && $organizationCustomers->isNotEmpty())
                                        <details>
                                            <summary class="cursor-pointer text-sm font-bold text-ui-primary">Confirmar entrega recebida e distribuir</summary>
                                            <form method="post" action="{{ route('delivery.buyer-requests.confirm-delivery', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" class="cx-request-fields mt-2">
                                                @csrf
                                                <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                                <input type="hidden" name="allocation_id" value="{{ $alloc->id }}">
                                                <input type="hidden" name="associate_id" value="{{ $alloc->associate_id }}">
                                                <label class="cx-field">
                                                    <span>Unidade destino</span>
                                                    <select class="cx-input" name="customer_id" required>
                                                        @foreach($organizationCustomers as $cust)
                                                            <option value="{{ $cust->id }}" @selected((int) $defaultCustomerId === (int) $cust->id)>{{ $cust->trade_name ?: $cust->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label class="cx-field">
                                                    <span>Qtd. entregue ({{ $unit }})</span>
                                                    <input class="cx-input" type="number" step="0.001" min="0.001" name="quantity" value="{{ (float) $alloc->quantity }}" required>
                                                </label>
                                                <label class="cx-field">
                                                    <span>Data</span>
                                                    <input class="cx-input" type="date" name="delivery_date" value="{{ now()->toDateString() }}">
                                                </label>
                                                <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">Confirmar e distribuir</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if(!$isCancelled && ($hasAllocationsTable || $organizationCustomers->isNotEmpty()))
                        <div class="flex flex-wrap gap-2">
                            @if($hasAllocationsTable && $eligibleAssociates->isNotEmpty())
                                <details class="flex-1 basis-60 min-w-0">
                                    <summary class="cx-btn cx-btn--sm list-none cursor-pointer inline-flex">
                                        <i class="ph ph-users-three" aria-hidden="true"></i>
                                        <span>Repartir com produtor</span>
                                    </summary>
                                    <form method="post" action="{{ route('delivery.buyer-requests.allocations.store', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" class="cx-request-fields cx-request-box mt-2">
                                        @csrf
                                        <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                        <label class="cx-field">
                                            <span>Produtor</span>
                                            <select class="cx-input" name="associate_id" required>
                                                <option value="">Selecione...</option>
                                                @foreach($eligibleAssociates as $assoc)
                                                    <option value="{{ $assoc->id }}">{{ $assoc->display_name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="cx-field">
                                            <span>Quantidade ({{ $unit }})</span>
                                            <input class="cx-input" type="number" step="0.001" min="0.001" name="quantity" value="{{ $freeToAssign > 0 ? $freeToAssign : (float) $row['pending_quantity'] }}" required>
                                        </label>
                                        <label class="cx-field">
                                            <span>Obs. (opcional)</span>
                                            <input class="cx-input" type="text" name="notes" placeholder="Ex.: Entregar até quarta">
                                        </label>
                                        <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">Atribuir e notificar</button>
                                    </form>
                                </details>
                            @endif

                            @if($eligibleAssociates->isNotEmpty() && $organizationCustomers->isNotEmpty())
                                <details class="flex-1 basis-60 min-w-0">
                                    <summary class="cx-btn cx-btn--sm cx-btn--primary list-none cursor-pointer inline-flex">
                                        <i class="ph ph-truck" aria-hidden="true"></i>
                                        <span>Confirmar entrega e distribuir</span>
                                    </summary>
                                    <form method="post" action="{{ route('delivery.buyer-requests.confirm-delivery', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" class="cx-request-fields cx-request-box mt-2">
                                        @csrf
                                        <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                        <label class="cx-field">
                                            <span>Produtor</span>
                                            <select class="cx-input" name="associate_id" required>
                                                <option value="">Selecione...</option>
                                                @foreach($eligibleAssociates as $assoc)
                                                    <option value="{{ $assoc->id }}">{{ $assoc->display_name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="cx-field">
                                            <span>Unidade destino</span>
                                            <select class="cx-input" name="customer_id" required>
                                                @foreach($organizationCustomers as $cust)
                                                    <option value="{{ $cust->id }}" @selected((int) $defaultCustomerId === (int) $cust->id)>{{ $cust->trade_name ?: $cust->name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="cx-field">
                                            <span>Qtd. ({{ $unit }})</span>
                                            <input class="cx-input" type="number" step="0.001" min="0.001" name="quantity" value="{{ $row['pending_quantity'] > 0 ? $row['pending_quantity'] : 1 }}" required>
                                        </label>
                                        <label class="cx-field">
                                            <span>Data</span>
                                            <input class="cx-input" type="date" name="delivery_date" value="{{ now()->toDateString() }}">
                                        </label>
                                        <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">Confirmar e distribuir</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        @if($record->notes)
            <div class="cx-alert cx-tone-neutral mt-3">
                <div>
                    <strong class="block text-sm mb-0.5">Observações do comprador</strong>
                    <span class="text-sm">{!! nl2br(e($record->notes)) !!}</span>
                </div>
            </div>
        @endif
    </x-campo.card>

    <div class="cx-grid-2 items-start">
        <x-campo.card title="Encaminhar ao registrador de entregas" subtitle="Notifica o registrador responsável e atualiza a organização compradora." icon="paper-plane-tilt" tone="emerald">
            <form method="post" action="{{ route('delivery.buyer-requests.forward', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" class="grid gap-3">
                @csrf
                <label class="cx-field">
                    <span>Responsável pelo atendimento</span>
                    <select class="cx-input" name="assigned_to">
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
                    <p class="m-0 text-xs text-ui-secondary">
                        Último encaminhamento: {{ $record->forwarded_at->format('d/m/Y H:i') }}
                        @if($record->forwarder) por {{ $record->forwarder->name }}@endif
                        @if($record->assignee) para {{ $record->assignee->name }}@endif.
                    </p>
                @endif
                <div class="flex justify-end">
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                        <span>Encaminhar e notificar</span>
                    </button>
                </div>
            </form>
        </x-campo.card>

        <x-campo.card title="Atualizar etapa e resposta" subtitle="Informe o andamento para a organização compradora." icon="check-square-offset" tone="info">
            <form method="post" action="{{ route('delivery.buyer-requests.workflow', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" class="grid gap-3">
                @csrf
                <label class="cx-field">
                    <span>Etapa operacional</span>
                    <select class="cx-input" name="workflow_status">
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
                <div class="flex justify-end">
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <i class="ph ph-floppy-disk" aria-hidden="true"></i>
                        <span>Salvar andamento</span>
                    </button>
                </div>
            </form>
        </x-campo.card>
    </div>

    @if($recentDistributions->isNotEmpty())
        <x-campo.card :title="'Distribuições após esta solicitação ('.$recentDistributions->count().')'" subtitle="Somente entregas registradas a partir do envio deste pedido." icon="truck" tone="info">
            <div class="grid gap-2">
                @foreach($recentDistributions as $dist)
                    <div class="flex flex-wrap justify-between gap-2 px-3 py-2 border border-ui-border rounded-ui-lg bg-ui-surface">
                        <div class="text-sm">
                            <strong>{{ $dist->product?->name }}</strong> · {{ $dist->customer?->trade_name ?: $dist->customer?->name }}
                            <div class="text-xs text-ui-secondary">{{ $dist->delivery_date?->format('d/m/Y') }} · Registrada em {{ $dist->created_at?->format('d/m/Y H:i') }}</div>
                        </div>
                        <strong class="tabular-nums">{{ number_format((float) $dist->quantity, 3, ',', '.') }} {{ $dist->product?->unit }}</strong>
                    </div>
                @endforeach
            </div>
        </x-campo.card>
    @endif
</main>
@endsection
