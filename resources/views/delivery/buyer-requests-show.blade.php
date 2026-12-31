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
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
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
                <div style="font-size:.84rem">{{ $record->cancellation_reason ?: 'Cancelada pela organização compradora.' }}</div>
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
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
                <div style="font-size:.86rem;color:var(--cx-text-soft);max-width:600px">
                    @if($record->open_for_members)
                        <strong style="color:var(--ui-color-success-strong,#15803d)">Aberta para reservas.</strong> Os produtores elegíveis do projeto podem solicitar parte da quantidade ou aderir ao saldo livre (sempre mediante sua aprovação).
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
        <div style="display:grid;gap:.9rem">
            @foreach($itemsCollection as $row)
                @php
                    $item = $row['item'];
                    $unit = $row['product']?->unit ?: 'un';
                    $allocations = $hasAllocationsTable ? $item->allocations->whereNotIn('status', ['cancelled', 'rejected']) : collect();
                    $reservedQty = (float) $allocations->whereIn('status', ['pending', 'approved'])->sum('quantity');
                    $freeToAssign = max(0, (float) $row['pending_quantity'] - $reservedQty);
                    $defaultCustomerId = $row['customer']?->id ?: ($organizationCustomers->first()?->id ?? 0);
                @endphp
                <article style="display:grid;gap:.75rem;padding:1rem;border:1px solid var(--cx-border);border-radius:16px;background:var(--cx-surface)">
                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.6rem">
                        <div style="display:flex;align-items:center;gap:.6rem;min-width:0;flex:1">
                            <x-campo-product-icon :name="$row['product']?->name" :size="36" />
                            <div style="min-width:0">
                                <strong style="display:block;font-size:1rem;color:var(--cx-text)">{{ $row['product']?->name }}</strong>
                                <small style="color:var(--cx-text-soft);font-size:.78rem">
                                    {{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: ($isGroupedMulti ? 'Todas as unidades (agrupado)' : '—')) }}
                                    · Unit.: R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}
                                </small>
                            </div>
                        </div>
                        <div style="text-align:right;flex:0 0 auto">
                            <strong style="display:block;font-size:1.25rem;font-weight:850;color:var(--ui-color-primary,#173d32);font-variant-numeric:tabular-nums;line-height:1.1">
                                {{ number_format($row['requested_quantity'], 3, ',', '.') }} {{ $unit }}
                            </strong>
                            <small style="font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:var(--cx-text-soft)">Solicitado</small>
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(105px,1fr));gap:.45rem">
                        <div style="padding:.5rem .65rem;border-radius:10px;background:var(--cx-surface-soft)">
                            <small style="display:block;font-size:.68rem;color:var(--cx-text-soft)">Pendente</small>
                            <strong style="font-size:.95rem;font-variant-numeric:tabular-nums;color:{{ $row['pending_quantity'] > 0 ? 'var(--ui-color-warning,#b45309)' : 'var(--ui-color-success-strong,#15803d)' }}">{{ number_format($row['pending_quantity'], 3, ',', '.') }} {{ $unit }}</strong>
                        </div>
                        <div style="padding:.5rem .65rem;border-radius:10px;background:var(--cx-surface-soft)">
                            <small style="display:block;font-size:.68rem;color:var(--cx-text-soft)">Distribuído</small>
                            <strong style="font-size:.95rem;font-variant-numeric:tabular-nums">{{ number_format($row['distributed_quantity'], 3, ',', '.') }} {{ $unit }}</strong>
                        </div>
                        @if($hasAllocationsTable)
                            <div style="padding:.5rem .65rem;border-radius:10px;background:var(--cx-surface-soft)">
                                <small style="display:block;font-size:.68rem;color:var(--cx-text-soft)">Reservado</small>
                                <strong style="font-size:.95rem;font-variant-numeric:tabular-nums">{{ number_format($reservedQty, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                            <div style="padding:.5rem .65rem;border-radius:10px;background:var(--cx-surface-soft)">
                                <small style="display:block;font-size:.68rem;color:var(--cx-text-soft)">Livre p/ repartir</small>
                                <strong style="font-size:.95rem;font-variant-numeric:tabular-nums">{{ number_format($freeToAssign, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                        @endif
                    </div>

                    @if($hasAllocationsTable && $allocations->isNotEmpty())
                        <div style="display:grid;gap:.4rem">
                            <small style="font-size:.73rem;font-weight:750;color:var(--cx-text-soft);text-transform:uppercase;letter-spacing:.04em">Cotas e reservas deste produto</small>
                            @foreach($allocations as $alloc)
                                <div style="display:grid;gap:.5rem;padding:.65rem .75rem;border:1px solid var(--cx-border);border-radius:12px;background:var(--cx-surface-soft)">
                                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem">
                                        <div style="min-width:0">
                                            <strong style="font-size:.86rem">{{ $alloc->associate?->display_name ?: 'Produtor' }}</strong>
                                            <span style="font-size:.86rem;font-weight:800;margin-left:.35rem;font-variant-numeric:tabular-nums">{{ number_format((float) $alloc->quantity, 3, ',', '.') }} {{ $unit }}</span>
                                            <small style="display:block;font-size:.72rem;color:var(--cx-text-soft)">
                                                {{ $alloc->origin === 'member_claim' ? 'Reserva pelo Portal do Membro' : 'Atribuída pelo registrador' }}
                                                @if($alloc->notes) · {{ $alloc->notes }}@endif
                                            </small>
                                        </div>
                                        <x-campo.pill :tone="$alloc->statusTone()">{{ $alloc->statusLabel() }}</x-campo.pill>
                                    </div>
                                    @if(!$isCancelled && $alloc->status === 'pending')
                                        <form method="post" action="{{ route('delivery.buyer-requests.allocations.review', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id, 'allocation' => $alloc->id]) }}" style="display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
                                            @csrf
                                            <input class="cx-input" type="number" step="0.001" min="0.001" name="quantity" value="{{ (float) $alloc->quantity }}" style="width:120px" aria-label="Quantidade">
                                            <button type="submit" name="decision" value="approved" class="cx-btn cx-btn--primary cx-btn--sm">Aprovar</button>
                                            <button type="submit" name="decision" value="rejected" class="cx-btn cx-btn--sm">Recusar</button>
                                        </form>
                                    @elseif(!$isCancelled && $alloc->status === 'approved' && $organizationCustomers->isNotEmpty())
                                        <details>
                                            <summary style="cursor:pointer;font-size:.78rem;font-weight:750;color:var(--ui-color-primary,#173d32)">Confirmar entrega recebida e distribuir</summary>
                                            <form method="post" action="{{ route('delivery.buyer-requests.confirm-delivery', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.5rem;margin-top:.55rem;align-items:end">
                                                @csrf
                                                <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                                <input type="hidden" name="allocation_id" value="{{ $alloc->id }}">
                                                <input type="hidden" name="associate_id" value="{{ $alloc->associate_id }}">
                                                <label class="cx-field">
                                                    <span>Unidade destino</span>
                                                    <select class="cx-select" name="customer_id" required>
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
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                            @if($hasAllocationsTable && $eligibleAssociates->isNotEmpty())
                                <details style="flex:1 1 240px">
                                    <summary class="cx-btn cx-btn--sm" style="list-style:none;cursor:pointer;display:inline-flex">
                                        <i class="ph ph-users-three" aria-hidden="true"></i>
                                        <span>Repartir com produtor</span>
                                    </summary>
                                    <form method="post" action="{{ route('delivery.buyer-requests.allocations.store', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:.5rem;margin-top:.6rem;padding:.75rem;border:1px solid var(--cx-border);border-radius:12px;background:var(--cx-surface-soft);align-items:end">
                                        @csrf
                                        <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                        <label class="cx-field">
                                            <span>Produtor</span>
                                            <select class="cx-select" name="associate_id" required>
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
                                <details style="flex:1 1 240px">
                                    <summary class="cx-btn cx-btn--sm cx-btn--primary" style="list-style:none;cursor:pointer;display:inline-flex">
                                        <i class="ph ph-truck" aria-hidden="true"></i>
                                        <span>Confirmar entrega e distribuir</span>
                                    </summary>
                                    <form method="post" action="{{ route('delivery.buyer-requests.confirm-delivery', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id]) }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:.5rem;margin-top:.6rem;padding:.75rem;border:1px solid var(--cx-border);border-radius:12px;background:var(--cx-surface-soft);align-items:end">
                                        @csrf
                                        <input type="hidden" name="buyer_request_item_id" value="{{ $item->id }}">
                                        <label class="cx-field">
                                            <span>Produtor</span>
                                            <select class="cx-select" name="associate_id" required>
                                                <option value="">Selecione...</option>
                                                @foreach($eligibleAssociates as $assoc)
                                                    <option value="{{ $assoc->id }}">{{ $assoc->display_name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="cx-field">
                                            <span>Unidade destino</span>
                                            <select class="cx-select" name="customer_id" required>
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
            <div class="cx-alert cx-tone-neutral" style="margin-top:.85rem">
                <div>
                    <strong style="display:block;font-size:.82rem;margin-bottom:.15rem">Observações do comprador</strong>
                    <span style="font-size:.85rem">{!! nl2br(e($record->notes)) !!}</span>
                </div>
            </div>
        @endif
    </x-campo.card>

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
