@extends('layouts.campo')

@section('title', 'Faturamento '.($receipt->formatted_number ?? '#'.$receipt->id))
@section('page-title', 'Detalhes do faturamento')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'billings', $tenantSlug);
    $statusVal = is_object($receipt->status) ? $receipt->status->value : (string) $receipt->status;
    $statusLabel = is_object($receipt->status) && method_exists($receipt->status, 'getLabel') ? $receipt->status->getLabel() : ucfirst($statusVal);
    $balance = max(0, (float) $receipt->total_net - (float) $receipt->amount_paid);
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero" style="min-height:30px;padding:0 10px;font-size:.76rem;margin-bottom:.45rem" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Faturamentos</a>
                <h1>{{ $receipt->formatted_number ?? ('Fatura #'.$receipt->id) }}</h1>
                <p>{{ $receipt->project?->title }} · Emissão: {{ $receipt->issued_at?->format('d/m/Y') }} · {{ $receipt->customer?->trade_name ?: ($receipt->customer?->name ?: 'Consolidado') }}</p>
            </div>
            <span class="bp-badge is-{{ $statusVal === 'paid' ? 'success' : 'warning' }}" style="font-size:.82rem;padding:.35rem .8rem">{{ $statusLabel }}</span>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Total bruto</span><strong>R$ {{ number_format((float) $receipt->total_gross, 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Total líquido</span><strong>R$ {{ number_format((float) $receipt->total_net, 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Pago</span><strong>R$ {{ number_format((float) $receipt->amount_paid, 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Saldo</span><strong>R$ {{ number_format($balance, 2, ',', '.') }}</strong></div>
        </div>
    </header>

    @if($authorizations->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-seal-check" aria-hidden="true"></i> Autorizações vinculadas</h2></div>
            @foreach($authorizations as $auth)
                <a class="bp-item" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $auth->id]) }}">
                    <div><strong>Versão {{ $auth->sequence }}</strong><small>Enviada em {{ $auth->sent_at?->format('d/m/Y H:i') }}</small></div>
                    <span class="bp-badge is-info">{{ $auth->status->label() }}</span>
                </a>
            @endforeach
        </section>
    @endif

    @if($receipt->documents->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-paperclip" aria-hidden="true"></i> Documentos e anexos</h2></div>
            <div class="bp-grid-cards">
                @foreach($receipt->documents as $doc)
                    <a class="bp-item" href="{{ route('buyer.billings.document', ['tenant' => $tenantSlug, 'receipt' => $receipt->id, 'document' => $doc->id]) }}">
                        <div><strong>{{ $doc->title ?: ($doc->original_name ?: 'Documento #'.$doc->id) }}</strong><small>{{ strtoupper(pathinfo((string) $doc->path, PATHINFO_EXTENSION) ?: 'ARQ') }}</small></div>
                        <i class="ph ph-download-simple" aria-hidden="true"></i>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="bp-panel">
        <div class="bp-panel-head"><h2><i class="ph-fill ph-package" aria-hidden="true"></i> Entregas incluídas ({{ $receipt->billingDistributions->count() }})</h2></div>
        <div class="bp-table-wrap">
            <table class="bp-table">
                <thead><tr><th>Data</th><th>Unidade</th><th>Produto</th><th class="bp-num">Qtd.</th><th class="bp-num">Unitário</th><th class="bp-num">Bruto</th></tr></thead>
                <tbody>
                @forelse($receipt->billingDistributions as $dist)
                    <tr>
                        <td>{{ $dist->delivery_date?->format('d/m/Y') }}</td>
                        <td>{{ $dist->customer?->trade_name ?: $dist->customer?->name }}</td>
                        <td><span style="display:inline-flex;align-items:center;gap:.4rem"><x-campo-product-icon :name="$dist->product?->name" :size="22" /> {{ $dist->product?->name }}</span></td>
                        <td class="bp-num">{{ number_format((float) $dist->quantity, 3, ',', '.') }} {{ $dist->product?->unit }}</td>
                        <td class="bp-num">R$ {{ number_format((float) $dist->unit_price, 2, ',', '.') }}</td>
                        <td class="bp-num"><strong>R$ {{ number_format((float) $dist->gross_value, 2, ',', '.') }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="color:var(--bp-muted)">Itens consolidados no resumo do documento.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($receipt->payments->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-wallet" aria-hidden="true"></i> Pagamentos registrados</h2></div>
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead><tr><th>Data</th><th>Forma</th><th class="bp-num">Valor</th></tr></thead>
                    <tbody>
                    @foreach($receipt->payments as $pay)
                        <tr>
                            <td>{{ $pay->payment_date?->format('d/m/Y') }}</td>
                            <td>{{ $pay->payment_method ?: '—' }}</td>
                            <td class="bp-num"><strong>R$ {{ number_format((float) $pay->amount, 2, ',', '.') }}</strong></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</main>
@endsection
