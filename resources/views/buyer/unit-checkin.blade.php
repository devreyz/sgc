@extends('layouts.security-public')

@section('title', 'Conferência de Entregas — '.($customer->trade_name ?: $customer->name))

@push('styles')
<style>
.bp-checkin {
    width: min(100%, 780px);
    margin: 0 auto;
    padding: 1.25rem .95rem 2.75rem;
    display: grid;
    gap: 1rem;
    color: var(--ui-color-text, #1d2922);
}
.bp-checkin-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: grid;
    gap: .32rem;
    padding: clamp(1.1rem, 2.8vw, 1.45rem) clamp(1.15rem, 3vw, 1.65rem);
    border-radius: 22px;
    background: var(--theme-gradient-hero, #173c2e);
    color: var(--theme-hero-text, #f6fbf7);
    box-shadow: var(--ui-shadow-primary, none);
    --cx-ring-size: 5.5rem;
}
.bp-checkin-hero::before {
    position: absolute;
    z-index: -1;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    content: "";
    background: radial-gradient(
        circle at 98% 145%,
        transparent calc(var(--cx-ring-size) - 1px),
        var(--theme-accent, #c7f464) var(--cx-ring-size),
        transparent calc(var(--cx-ring-size) + 1px),
        transparent calc(var(--cx-ring-size) * 1.375 - 1px),
        var(--theme-accent, #c7f464) calc(var(--cx-ring-size) * 1.375),
        transparent calc(var(--cx-ring-size) * 1.375 + 1px),
        transparent calc(var(--cx-ring-size) * 1.77 - 1px),
        var(--theme-accent, #c7f464) calc(var(--cx-ring-size) * 1.77),
        transparent calc(var(--cx-ring-size) * 1.77 + 1px)
    );
    opacity: .12;
}
.bp-checkin-eyebrow {
    font-size: .7rem;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--theme-accent, #c7f464);
}
.bp-checkin-hero h1 {
    margin: 0;
    font-size: clamp(1.22rem, 3vw, 1.55rem);
    font-weight: 830;
    line-height: 1.2;
}
.bp-checkin-hero p {
    margin: 0;
    font-size: .84rem;
    color: var(--theme-hero-muted, rgba(246, 251, 247, .85));
}
.bp-checkin-panel {
    display: grid;
    gap: .9rem;
    padding: clamp(1rem, 2.5vw, 1.3rem);
    border: 1px solid var(--ui-color-border, #d9e0d7);
    border-radius: var(--ui-radius-card, 1.25rem);
    background: var(--ui-color-surface, #fffefb);
    box-shadow: var(--ui-shadow-sm, none);
}
.bp-checkin-alert {
    padding: .85rem 1rem;
    border-radius: 14px;
    font-size: .88rem;
    font-weight: 700;
    border: 1px solid transparent;
}
.bp-checkin-alert.is-success {
    background: var(--ui-color-success-soft, #edf8f1);
    border-color: color-mix(in srgb, var(--ui-color-success, #22864c) 32%, transparent);
    color: var(--ui-color-success-strong, #166534);
}
.bp-checkin-alert.is-danger {
    background: var(--ui-color-danger-soft, #fff1f1);
    border-color: color-mix(in srgb, var(--ui-color-danger, #cf5050) 34%, transparent);
    color: var(--ui-color-danger-strong, #991b1b);
}
.bp-checkin-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
    gap: .68rem;
}
.bp-checkin-field {
    display: grid;
    gap: .28rem;
    font-size: .76rem;
    font-weight: 760;
    color: var(--ui-color-text-secondary, #5a6a60);
}
.bp-checkin-input {
    width: 100%;
    min-height: 42px;
    padding: .48rem .72rem;
    border: 1px solid var(--ui-color-border-strong, #bbc9bd);
    border-radius: 11px;
    background: var(--ui-color-surface, #fffefb);
    color: var(--ui-color-text, #1d2922);
    font: inherit;
    font-size: .9rem;
}
.bp-checkin-textarea {
    min-height: 92px;
    resize: vertical;
}
.bp-checkin-row {
    display: flex;
    flex-wrap: wrap;
    gap: .55rem;
}
.bp-checkin-row .bp-checkin-input {
    flex: 1 1 200px;
}
.bp-checkin-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    min-height: 44px;
    padding: 0 18px;
    border: 0;
    border-radius: 12px;
    background: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
    color: var(--theme-on-emerald, #fff);
    font: inherit;
    font-size: .9rem;
    font-weight: 800;
    cursor: pointer;
}
.bp-checkin-items {
    display: grid;
    gap: .52rem;
}
.bp-checkin-item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 128px;
    gap: .65rem;
    align-items: center;
    padding: .7rem .82rem;
    border: 1px solid var(--ui-color-border, #d9e0d7);
    border-radius: 13px;
    background: var(--ui-color-surface-soft, #f2f4ef);
}
.bp-checkin-item strong {
    display: block;
    font-size: .88rem;
    overflow-wrap: anywhere;
}
.bp-checkin-item small {
    color: var(--ui-color-text-secondary, #5a6a60);
    font-size: .75rem;
}
.bp-checkin-item .bp-checkin-input {
    min-height: 40px;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.bp-checkin-sub {
    display: grid;
    gap: .22rem;
    padding: .75rem .88rem;
    border: 1px solid var(--ui-color-border, #d9e0d7);
    border-radius: 12px;
    background: var(--ui-color-surface-soft, #f2f4ef);
}
.bp-checkin-sub-head {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: .4rem;
}
.bp-checkin-status {
    padding: .18rem .58rem;
    border-radius: 999px;
    background: var(--theme-emerald-soft, #eef5ef);
    color: var(--ui-color-primary, #173c2e);
    font-size: .7rem;
    font-weight: 800;
}
html[data-theme="dark"] .bp-checkin-status {
    color: var(--theme-accent, #c7f464);
}
html[data-theme="dark"] .bp-checkin :is(input, select, textarea) {
    color-scheme: dark;
}
@media (max-width: 480px) {
    .bp-checkin-item {
        grid-template-columns: 1fr;
    }
}
</style>
@endpush

@section('content')
<div class="bp-checkin">
    @if(session('success'))
        <div class="bp-checkin-alert is-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bp-checkin-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <header class="bp-checkin-hero">
        <span class="bp-checkin-eyebrow">Unidade recebedora autorizada · {{ $tenant->name }}</span>
        <h1>{{ $customer->trade_name ?: $customer->name }}</h1>
        <p>{{ $organization?->name }}@if($project) · {{ $project->title }}@endif · Responsável: {{ $authorization->authorized_name }}</p>
    </header>

    @if($billings->isNotEmpty())
        <form method="GET" class="bp-checkin-panel">
            <label for="checkin-receipt-select" class="bp-checkin-field">
                <span>Selecionar faturamento para conferir</span>
            </label>
            <div class="bp-checkin-row">
                <select id="checkin-receipt-select" name="receipt_id" class="bp-checkin-input">
                    @foreach($billings as $b)
                        <option value="{{ $b->id }}" @selected($selectedReceipt?->id === $b->id)>{{ $b->formatted_number }} — {{ $b->project?->title }}</option>
                    @endforeach
                </select>
                <button type="submit" class="bp-checkin-btn">Carregar itens</button>
            </div>
        </form>
    @endif

    <form method="POST" action="{{ route('buyer.unit-checkin.store', ['tenant' => $tenant->slug, 'token' => $authorization->token]) }}" class="bp-checkin-panel">
        @csrf
        <input type="hidden" name="customer_billing_receipt_id" value="{{ $selectedReceipt?->id }}">

        <div class="bp-checkin-fields">
            <label class="bp-checkin-field">
                <span>O que deseja enviar?</span>
                <select name="kind" required class="bp-checkin-input">
                    @if($authorization->can_record_deliveries)
                        <option value="delivery_report">Informar o que foi entregue</option>
                    @endif
                    @if($authorization->can_request_conference)
                        <option value="conference_request">Solicitar conferência</option>
                        <option value="correction_request">Solicitar correção</option>
                    @endif
                </select>
            </label>
            <label class="bp-checkin-field">
                <span>Data da entrega</span>
                <input type="date" name="delivery_date" value="{{ old('delivery_date', now()->toDateString()) }}" class="bp-checkin-input">
            </label>
            <label class="bp-checkin-field">
                <span>Seu nome</span>
                <input type="text" name="submitted_by_name" value="{{ old('submitted_by_name', $authorization->authorized_name) }}" maxlength="160" class="bp-checkin-input">
            </label>
        </div>

        @if($expectedItems->isNotEmpty())
            <div class="bp-checkin-items">
                <strong style="font-size:.86rem">Produtos previstos ({{ $expectedItems->count() }})</strong>
                @foreach($expectedItems as $idx => $item)
                    <div class="bp-checkin-item">
                        <div style="min-width:0">
                            <strong>{{ $item['product_name'] }}</strong>
                            <small>Previsto: {{ number_format((float) $item['expected_quantity'], 3, ',', '.') }} {{ $item['unit'] }}</small>
                            <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $item['product_id'] }}">
                            <input type="hidden" name="items[{{ $idx }}][product_name]" value="{{ $item['product_name'] }}">
                            <input type="hidden" name="items[{{ $idx }}][unit]" value="{{ $item['unit'] }}">
                            <input type="hidden" name="items[{{ $idx }}][expected_quantity]" value="{{ $item['expected_quantity'] }}">
                        </div>
                        <input type="number" step="0.001" min="0" inputmode="decimal" name="items[{{ $idx }}][received_quantity]" placeholder="Recebido" class="bp-checkin-input">
                    </div>
                @endforeach
            </div>
        @endif

        <label class="bp-checkin-field">
            <span>Observações / solicitação de correção</span>
            <textarea name="notes" maxlength="2000" placeholder="Descreva divergências, faltas, produtos não listados ou o motivo da conferência..." class="bp-checkin-input bp-checkin-textarea">{{ old('notes') }}</textarea>
        </label>

        <button type="submit" class="bp-checkin-btn">Enviar conferência / registro</button>
    </form>

    @if($recentSubmissions->isNotEmpty())
        <section class="bp-checkin-panel">
            <strong style="font-size:.92rem">Envios recentes desta unidade</strong>
            @foreach($recentSubmissions as $sub)
                <div class="bp-checkin-sub">
                    <div class="bp-checkin-sub-head">
                        <strong style="font-size:.84rem">{{ $sub->kindLabel() }}</strong>
                        <span class="bp-checkin-status">{{ $sub->statusLabel() }}</span>
                    </div>
                    <small style="color:var(--ui-color-text-secondary,#5a6a60);font-size:.75rem">{{ $sub->created_at?->format('d/m/Y H:i') }}@if($sub->receipt) · {{ $sub->receipt->formatted_number }}@endif</small>
                    @if($sub->review_notes)<small style="font-size:.78rem"><strong>Resposta:</strong> {{ $sub->review_notes }}</small>@endif
                </div>
            @endforeach
        </section>
    @endif
</div>
@endsection
