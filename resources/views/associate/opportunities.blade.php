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
            <div style="display:grid;gap:.65rem">
                @foreach($incomingNegotiations as $neg)
                    @php $unit = $neg->item?->product?->unit ?: 'un'; @endphp
                    <article style="display:grid;gap:.55rem;padding:.85rem;border:1px solid var(--cx-border);border-radius:14px;background:var(--cx-surface)">
                        <div>
                            <strong>{{ $neg->fromAssociate?->display_name ?: 'Outro produtor' }}</strong> propôs dividir <strong>{{ $neg->item?->product?->name }}</strong>
                            <div style="font-size:.82rem;color:var(--cx-text-soft)">
                                Ele entrega: <strong>{{ number_format((float) $neg->proposed_from_quantity, 3, ',', '.') }} {{ $unit }}</strong>
                                · Você entrega: <strong>{{ number_format((float) $neg->proposed_to_quantity, 3, ',', '.') }} {{ $unit }}</strong>
                            </div>
                            @if($neg->message)
                                <div style="font-size:.8rem;margin-top:.2rem">"{{ $neg->message }}"</div>
                            @endif
                        </div>
                        <form method="post" action="{{ route('associate.opportunities.negotiation.respond', ['tenant' => $tenant->slug, 'negotiation' => $neg->id]) }}" style="display:flex;gap:.5rem;flex-wrap:wrap">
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
                <div style="display:grid;gap:.8rem">
                    @foreach($items as $row)
                        @php
                            $item = $row['item'];
                            $unit = $row['product']?->unit ?: 'un';
                            $myAlloc = $row['my_allocation'];
                            $others = $row['other_allocations'];
                            $free = (float) $row['available_to_claim'];
                        @endphp
                        <article style="display:grid;gap:.65rem;padding:.95rem;border:1px solid var(--cx-border);border-radius:16px;background:var(--cx-surface)">
                            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.55rem">
                                <div style="display:flex;align-items:center;gap:.55rem;min-width:0">
                                    <x-campo-product-icon :name="$row['product']?->name" :size="34" />
                                    <div>
                                        <strong style="display:block;font-size:1rem">{{ $row['product']?->name }}</strong>
                                        <small style="color:var(--cx-text-soft)">{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: 'Múltiplas unidades') }}</small>
                                    </div>
                                </div>
                                <div style="text-align:right">
                                    <strong style="display:block;font-size:1.2rem;font-weight:850;color:var(--ui-color-primary,#173d32);font-variant-numeric:tabular-nums">{{ number_format($free, 3, ',', '.') }} {{ $unit }}</strong>
                                    <small style="font-size:.68rem;text-transform:uppercase;color:var(--cx-text-soft)">Disponível p/ reservar</small>
                                </div>
                            </div>

                            <div style="display:flex;flex-wrap:wrap;gap:.65rem;font-size:.78rem;color:var(--cx-text-soft)">
                                <span>Pedido: <strong>{{ number_format((float) $row['requested_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                                <span>Reservado: <strong>{{ number_format((float) $row['reserved_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                                <span>Entregue: <strong>{{ number_format((float) $row['distributed_quantity'], 3, ',', '.') }} {{ $unit }}</strong></span>
                            </div>

                            @if($myAlloc)
                                <div style="display:grid;gap:.5rem;padding:.7rem;border-radius:12px;background:var(--cx-surface-soft);border:1px solid var(--cx-border)">
                                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem">
                                        <strong style="font-size:.86rem">Sua reserva: {{ number_format((float) $myAlloc->quantity, 3, ',', '.') }} {{ $unit }}</strong>
                                        <x-campo.pill :tone="$myAlloc->statusTone()">{{ $myAlloc->statusLabel() }}</x-campo.pill>
                                    </div>
                                    @if($myAlloc->status === 'pending')
                                        <form method="post" action="{{ route('associate.opportunities.update', ['tenant' => $tenant->slug, 'allocation' => $myAlloc->id]) }}" style="display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
                                            @csrf
                                            <input class="cx-input" type="number" step="0.001" min="0.001" name="quantity" value="{{ (float) $myAlloc->quantity }}" style="width:120px" aria-label="Nova quantidade">
                                            <button type="submit" name="action" value="update" class="cx-btn cx-btn--sm cx-btn--primary">Atualizar</button>
                                            <button type="submit" name="action" value="cancel" class="cx-btn cx-btn--sm">Cancelar reserva</button>
                                        </form>
                                    @endif
                                </div>
                            @elseif($req->open_for_members && $free > 0)
                                <form method="post" action="{{ route('associate.opportunities.claim', ['tenant' => $tenant->slug, 'item' => $item->id]) }}" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:end">
                                    @csrf
                                    <label class="cx-field" style="flex:0 0 145px">
                                        <span>Quantidade ({{ $unit }})</span>
                                        <input class="cx-input" type="number" step="0.001" min="0.001" max="{{ $free }}" name="quantity" value="{{ $free }}" required>
                                    </label>
                                    <label class="cx-field" style="flex:1 1 180px">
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
                                <div style="display:grid;gap:.35rem;padding-top:.45rem;border-top:1px solid var(--cx-border)">
                                    <small style="font-size:.72rem;font-weight:750;color:var(--cx-text-soft)">Outros produtores neste item:</small>
                                    @foreach($others as $other)
                                        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.4rem;font-size:.82rem">
                                            <span><strong>{{ $other->associate?->display_name ?: 'Produtor' }}</strong> · {{ number_format((float) $other->quantity, 3, ',', '.') }} {{ $unit }} ({{ $other->statusLabel() }})</span>
                                        </div>
                                    @endforeach

                                    @if($hasNegTable && $req->open_for_members)
                                        <details>
                                            <summary style="cursor:pointer;font-size:.78rem;font-weight:750;color:var(--ui-color-primary,#173d32)">Propor divisão com outro produtor</summary>
                                            <form method="post" action="{{ route('associate.opportunities.negotiate', ['tenant' => $tenant->slug, 'item' => $item->id]) }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.45rem;margin-top:.5rem;padding:.65rem;border-radius:12px;background:var(--cx-surface-soft);align-items:end">
                                                @csrf
                                                <label class="cx-field">
                                                    <span>Combinar com</span>
                                                    <select class="cx-select" name="to_associate_id" required>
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
