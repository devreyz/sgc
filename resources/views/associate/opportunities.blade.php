@extends('layouts.campo')

@section('title', 'Pedidos disponíveis para entrega')
@section('page-title', 'Oportunidades')
@section('user-role', 'Produtor')

@include('associate._campo')

@section('content')
<main class="cx-page">
    <x-campo.hero
        :back-url="route('associate.dashboard', ['tenant' => $tenant->slug])"
        back-label="Meu painel"
        title="Pedidos disponíveis para entrega"
        subtitle="Veja o que as organizações pediram, reserve a quantidade que você pode entregar ou combine a divisão com outros produtores."
    />

    @if($incomingNegotiations->isNotEmpty())
        <x-campo.card :title="'Propostas de divisão para você ('.$incomingNegotiations->count().')'" subtitle="Ao aceitar, as novas quantidades vão para aprovação do registrador." icon="handshake" tone="warning">
            <div class="grid gap-3">
                @foreach($incomingNegotiations as $neg)
                    @php $unit = $neg->item?->product?->unit ?: 'un'; @endphp
                    <article class="cx-request-card">
                        <div>
                            <strong>{{ $neg->fromAssociate?->display_name ?: 'Outro produtor' }}</strong> propôs dividir <strong>{{ $neg->item?->product?->name }}</strong>
                            <div class="text-xs text-ui-secondary">
                                Ele entrega: <strong>{{ number_format((float) $neg->proposed_from_quantity, 3, ',', '.') }} {{ $unit }}</strong>
                                · Você entrega: <strong>{{ number_format((float) $neg->proposed_to_quantity, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                            @if($neg->message)
                                <div class="text-sm mt-1">"{{ $neg->message }}"</div>
                            @endif
                        </div>
                        <form method="post" action="{{ route('associate.opportunities.negotiation.respond', ['tenant' => $tenant->slug, 'negotiation' => $neg->id]) }}" class="flex gap-2 flex-wrap">
                            @csrf
                            <button type="submit" name="decision" value="accepted" class="cx-btn cx-btn--primary cx-btn--sm">Aceitar divisão</button>
                            <button type="submit" name="decision" value="rejected" class="cx-btn cx-btn--sm">Recusar</button>
                        </form>
                    </article>
                @endforeach
            </div>
        </x-campo.card>
    @endif

    @if($opportunities->isEmpty())
        <x-campo.card title="Nenhum pedido aberto no momento" subtitle="Quando o registrador abrir uma solicitação para os produtores, ela aparecerá aqui e você receberá uma notificação." icon="package" tone="neutral">
            <x-campo.empty icon="handshake" title="Tudo tranquilo por aqui" text="A participação é opcional — você também pode continuar registrando suas entregas normalmente com o registrador." />
        </x-campo.card>
    @else
        @foreach($opportunities as $entry)
            @php
                $req = $entry['request'];
                $items = $entry['items'];
            @endphp
            <x-campo.card
                :title="'Solicitação #'.$req->id.' · '.($req->organization?->short_name ?: $req->organization?->name)"
                :subtitle="$req->salesProject?->title.' · Enviada em '.$req->created_at?->format('d/m/Y')"
                icon="clipboard-text"
                tone="emerald"
            >
                <div class="grid gap-3">
                    @foreach($items as $row)
                        @php
                            $item = $row['item'];
                            $unit = $row['product']?->unit ?: 'un';
                            $myAlloc = $row['my_allocation'];
                            $others = $row['other_allocations'];
                            $free = (float) $row['available_to_claim'];
                        @endphp
                        <article class="cx-request-card">
                            <div class="flex flex-wrap justify-between gap-3 items-start">
                                <div class="flex items-center gap-2 min-w-0">
                                    <x-campo-product-icon :name="$row['product']?->name" :size="34" />
                                    <div>
                                        <strong class="block text-base">{{ $row['product']?->name }}</strong>
                                        <small class="text-ui-secondary">{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: 'Múltiplas unidades') }}</small>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <strong class="block text-xl font-extrabold text-ui-primary tabular-nums leading-tight">{{ number_format($free, 3, ',', '.') }} {{ $unit }}</strong>
                                    <small class="text-xs uppercase text-ui-secondary">Disponível p/ reservar</small>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-3 text-xs text-ui-secondary">
                                <span>Pedido: <strong>{{ number_format((float) $row['requested_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                                <span>Reservado: <strong>{{ number_format((float) $row['reserved_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                                <span>Entregue: <strong>{{ number_format((float) $row['distributed_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                            </div>

                            @if($myAlloc)
                                <div class="cx-request-box">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <strong class="text-sm">Sua reserva: {{ number_format((float) $myAlloc->quantity, 3, ',', '.') }} {{ $unit }}</strong>
                                        <x-campo.pill :tone="$myAlloc->statusTone()">{{ $myAlloc->statusLabel() }}</x-campo.pill>
                                    </div>
                                    @if($myAlloc->status === 'pending')
                                        <form method="post" action="{{ route('associate.opportunities.update', ['tenant' => $tenant->slug, 'allocation' => $myAlloc->id]) }}" class="flex flex-wrap gap-2 items-center">
                                            @csrf
                                            <input class="cx-input max-w-30" type="number" step="0.001" min="0.001" name="quantity" value="{{ (float) $myAlloc->quantity }}" aria-label="Nova quantidade">
                                            <button type="submit" name="action" value="update" class="cx-btn cx-btn--sm cx-btn--primary">Atualizar</button>
                                            <button type="submit" name="action" value="cancel" class="cx-btn cx-btn--sm">Cancelar reserva</button>
                                        </form>
                                    @endif
                                </div>
                            @elseif($req->open_for_members && $free > 0)
                                <form method="post" action="{{ route('associate.opportunities.claim', ['tenant' => $tenant->slug, 'item' => $item->id]) }}" class="flex flex-wrap gap-2 items-end">
                                    @csrf
                                    <label class="cx-field basis-36">
                                        <span>Quantidade ({{ $unit }})</span>
                                        <input class="cx-input" type="number" step="0.001" min="0.001" max="{{ $free }}" name="quantity" value="{{ $free }}" required>
                                    </label>
                                    <label class="cx-field flex-1 basis-45 min-w-0">
                                        <span>Observação (opcional)</span>
                                        <input class="cx-input" type="text" name="notes" placeholder="Ex.: Posso levar amanhã cedo">
                                    </label>
                                    <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">
                                        <i class="ph ph-hand-raising" aria-hidden="true"></i>
                                        <span>Reservar parte</span>
                                    </button>
                                </form>
                            @endif

                            @if($others->isNotEmpty())
                                <div class="grid gap-1.5 pt-2 border-t border-ui-border">
                                    <small class="text-xs font-bold text-ui-secondary">Outros produtores neste item:</small>
                                    @foreach($others as $other)
                                        <div class="flex flex-wrap justify-between items-center gap-2 text-sm">
                                            <span><strong>{{ $other->associate?->display_name ?: 'Produtor' }}</strong> · {{ number_format((float) $other->quantity, 3, ',', '.') }} {{ $unit }} ({{ $other->statusLabel() }})</span>
                                        </div>
                                    @endforeach

                                    @if($hasNegTable && $req->open_for_members)
                                        <details>
                                            <summary class="cursor-pointer text-sm font-bold text-ui-primary">Propor divisão com outro produtor</summary>
                                            <form method="post" action="{{ route('associate.opportunities.negotiate', ['tenant' => $tenant->slug, 'item' => $item->id]) }}" class="cx-request-fields cx-request-box mt-2">
                                                @csrf
                                                <label class="cx-field">
                                                    <span>Combinar com</span>
                                                    <select class="cx-input" name="to_associate_id" required>
                                                        @foreach($others as $other)
                                                            <option value="{{ $other->associate_id }}">{{ $other->associate?->display_name ?: 'Produtor' }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label class="cx-field">
                                                    <span>Minha parte ({{ $unit }})</span>
                                                    <input class="cx-input" type="number" step="0.001" min="0.001" name="proposed_from_quantity" value="{{ round(((float) $row['pending_quantity']) / 2, 3) }}" required>
                                                </label>
                                                <label class="cx-field">
                                                    <span>Parte dele ({{ $unit }})</span>
                                                    <input class="cx-input" type="number" step="0.001" min="0.001" name="proposed_to_quantity" value="{{ round(((float) $row['pending_quantity']) / 2, 3) }}" required>
                                                </label>
                                                <label class="cx-field">
                                                    <span>Mensagem</span>
                                                    <input class="cx-input" type="text" name="message" placeholder="Opcional">
                                                </label>
                                                <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">Enviar proposta</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            </x-campo.card>
        @endforeach
    @endif
</main>
@endsection
