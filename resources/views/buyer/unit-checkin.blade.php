@extends('layouts.security-public')

@section('title', 'Conferência de Entregas — '.($customer->trade_name ?: $customer->name))

@section('content')
<div style="width:min(100%, 760px);margin:0 auto;padding:1.25rem .9rem 2.5rem;display:grid;gap:1rem">
    @if(session('success'))
        <div style="padding:.85rem 1rem;border-radius:14px;background:var(--ui-color-success-soft,#edf8f1);border:1px solid rgba(34,134,76,.3);color:var(--ui-color-success-strong,#166534);font-size:.88rem;font-weight:700">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div style="padding:.85rem 1rem;border-radius:14px;background:var(--ui-color-danger-soft,#fff1f1);border:1px solid rgba(207,80,80,.35);color:var(--ui-color-danger-strong,#991b1b);font-size:.88rem;font-weight:700">
            {{ $errors->first() }}
        </div>
    @endif

    <header style="padding:1.3rem 1.35rem;border-radius:1.35rem;background:var(--theme-gradient-hero,#173c2e);color:var(--theme-hero-text,#f6fbf7);display:grid;gap:.45rem">
        <span style="font-size:.72rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--theme-accent,#c7f464)">
            Unidade recebedora autorizada · {{ $tenant->name }}
        </span>
        <h1 style="margin:0;font-size:1.35rem;font-weight:830;line-height:1.2">
            {{ $customer->trade_name ?: $customer->name }}
        </h1>
        <p style="margin:0;font-size:.84rem;opacity:.88">
            {{ $organization?->name }}@if($project) · {{ $project->title }}@endif · Responsável: {{ $authorization->authorized_name }}
        </p>
    </header>

    @if($billings->isNotEmpty())
        <form method="GET" style="display:grid;gap:.35rem;padding:.9rem 1rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:1rem;background:var(--ui-color-surface,#fffefb)">
            <label for="checkin-receipt-select" style="font-size:.78rem;font-weight:800;color:var(--ui-color-text-secondary,#5a6a60)">Selecionar faturamento para conferir</label>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <select id="checkin-receipt-select" name="receipt_id" style="flex:1;min-width:190px;min-height:42px;padding:.45rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                    @foreach($billings as $b)
                        <option value="{{ $b->id }}" @selected($selectedReceipt?->id === $b->id)>{{ $b->formatted_number }} — {{ $b->project?->title }}</option>
                    @endforeach
                </select>
                <button type="submit" style="min-height:42px;padding:0 16px;border:0;border-radius:11px;background:var(--ui-color-primary,#173c2e);color:#fff;font:inherit;font-weight:750;cursor:pointer">Carregar itens</button>
            </div>
        </form>
    @endif

    <form method="POST" action="{{ route('buyer.unit-checkin.store', ['tenant' => $tenant->slug, 'token' => $authorization->token]) }}" style="display:grid;gap:.9rem;padding:1.15rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:1.15rem;background:var(--ui-color-surface,#fffefb)">
        @csrf
        <input type="hidden" name="customer_billing_receipt_id" value="{{ $selectedReceipt?->id }}">

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:.65rem">
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:750;color:var(--ui-color-text-secondary,#5a6a60)">O que deseja enviar?
                <select name="kind" required style="min-height:42px;padding:.45rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                    @if($authorization->can_record_deliveries)
                        <option value="delivery_report">Informar o que foi entregue</option>
                    @endif
                    @if($authorization->can_request_conference)
                        <option value="conference_request">Solicitar conferência</option>
                        <option value="correction_request">Solicitar correção</option>
                    @endif
                </select>
            </label>
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:750;color:var(--ui-color-text-secondary,#5a6a60)">Data da entrega
                <input type="date" name="delivery_date" value="{{ old('delivery_date', now()->toDateString()) }}" style="min-height:42px;padding:.45rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
            </label>
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:750;color:var(--ui-color-text-secondary,#5a6a60)">Seu nome
                <input type="text" name="submitted_by_name" value="{{ old('submitted_by_name', $authorization->authorized_name) }}" maxlength="160" style="min-height:42px;padding:.45rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
            </label>
        </div>

        @if($expectedItems->isNotEmpty())
            <div style="display:grid;gap:.5rem">
                <strong style="font-size:.86rem">Produtos previstos ({{ $expectedItems->count() }})</strong>
                @foreach($expectedItems as $idx => $item)
                    <div style="display:grid;grid-template-columns:1fr 125px;gap:.6rem;align-items:center;padding:.65rem .75rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:12px;background:var(--ui-color-surface-soft,#f2f4ef)">
                        <div style="min-width:0">
                            <strong style="display:block;font-size:.88rem">{{ $item['product_name'] }}</strong>
                            <small style="color:var(--ui-color-text-secondary,#5a6a60);font-size:.75rem">Previsto: {{ number_format((float) $item['expected_quantity'], 3, ',', '.') }} {{ $item['unit'] }}</small>
                            <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $item['product_id'] }}">
                            <input type="hidden" name="items[{{ $idx }}][product_name]" value="{{ $item['product_name'] }}">
                            <input type="hidden" name="items[{{ $idx }}][unit]" value="{{ $item['unit'] }}">
                            <input type="hidden" name="items[{{ $idx }}][expected_quantity]" value="{{ $item['expected_quantity'] }}">
                        </div>
                        <input type="number" step="0.001" min="0" inputmode="decimal" name="items[{{ $idx }}][received_quantity]" placeholder="Recebido" style="min-height:40px;padding:.4rem .6rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);text-align:right;font:inherit">
                    </div>
                @endforeach
            </div>
        @endif

        <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:750;color:var(--ui-color-text-secondary,#5a6a60)">Observações / solicitação de correção
            <textarea name="notes" maxlength="2000" placeholder="Descreva divergências, faltas, produtos não listados ou o motivo da conferência..." style="min-height:90px;padding:.6rem .75rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">{{ old('notes') }}</textarea>
        </label>

        <button type="submit" style="min-height:46px;border:0;border-radius:12px;background:var(--ui-color-primary,#173c2e);color:#fff;font:inherit;font-size:.94rem;font-weight:800;cursor:pointer">
            Enviar conferência / registro
        </button>
    </form>

    @if($recentSubmissions->isNotEmpty())
        <section style="display:grid;gap:.6rem;padding:1rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:1.15rem;background:var(--ui-color-surface,#fffefb)">
            <strong style="font-size:.92rem">Envios recentes desta unidade</strong>
            @foreach($recentSubmissions as $sub)
                <div style="padding:.7rem .85rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:12px;background:var(--ui-color-surface-soft,#f2f4ef);display:grid;gap:.2rem">
                    <div style="display:flex;justify-content:space-between;gap:.5rem;align-items:center;flex-wrap:wrap">
                        <strong style="font-size:.84rem">{{ $sub->kindLabel() }}</strong>
                        <span style="font-size:.72rem;font-weight:800;color:var(--ui-color-primary,#173c2e)">{{ $sub->statusLabel() }}</span>
                    </div>
                    <small style="color:var(--ui-color-text-secondary,#5a6a60);font-size:.75rem">{{ $sub->created_at?->format('d/m/Y H:i') }}@if($sub->receipt) · {{ $sub->receipt->formatted_number }}@endif</small>
                    @if($sub->review_notes)<small style="font-size:.78rem;color:var(--ui-color-text,#1d2922)"><strong>Resposta:</strong> {{ $sub->review_notes }}</small>@endif
                </div>
            @endforeach
        </section>
    @endif
</div>
@endsection
