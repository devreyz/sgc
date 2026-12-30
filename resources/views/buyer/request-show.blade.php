@extends('layouts.campo')

@section('title', 'Solicitação #'.$buyerRequest->id)
@section('page-title', 'Solicitação #'.$buyerRequest->id)
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero" style="min-height:30px;padding:0 10px;font-size:.76rem;margin-bottom:.45rem" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $buyerRequest->salesProject]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> {{ $buyerRequest->salesProject?->title }}</a>
                <h1>Solicitação #{{ $buyerRequest->id }}</h1>
                <p>{{ $buyerRequest->customer?->trade_name ?: ($buyerRequest->customer?->name ?: 'Várias unidades') }} · Criada em {{ $buyerRequest->created_at?->format('d/m/Y H:i') }}</p>
            </div>
            <span class="bp-badge is-info" style="font-size:.82rem;padding:.35rem .8rem">{{ $buyerRequest->statusLabel() }}</span>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Solicitado</span><strong>{{ number_format($summary['requested'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Distribuído</span><strong>{{ number_format($summary['distributed'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Pendente</span><strong>{{ number_format($summary['pending'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Valor atendido</span><strong>R$ {{ number_format((float) $summary['total_value'], 2, ',', '.') }}</strong></div>
        </div>
    </header>

    <section class="bp-panel">
        <div class="bp-panel-head"><h2><i class="ph-fill ph-package" aria-hidden="true"></i> Itens solicitados</h2></div>
        <div class="bp-table-wrap">
            <table class="bp-table">
                <thead><tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Pendente</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th></tr></thead>
                <tbody>
                @foreach($summary['items'] as $row)
                    <tr>
                        <td>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: '—') }}</td>
                        <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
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
        @if($buyerRequest->notes)
            <div style="padding:.8rem;border-radius:12px;background:var(--bp-soft);border:1px solid var(--bp-line);font-size:.86rem">
                <strong>Observações:</strong> {{ $buyerRequest->notes }}
            </div>
        @endif
    </section>
</main>
@endsection
