@extends('layouts.campo')

@section('title', $project->title)
@section('page-title', $project->title)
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
    @if($errors->any())<div class="bp-alert is-danger">{{ $errors->first() }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero" style="min-height:30px;padding:0 10px;font-size:.76rem;margin-bottom:.45rem" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Projetos</a>
                <h1>{{ $project->title }}</h1>
                <p>{{ $customers->count() }} unidade(s) vinculada(s) · {{ $project->start_date?->format('d/m/Y') ?: '—' }} a {{ $project->end_date?->format('d/m/Y') ?: '—' }}</p>
            </div>
            <div class="bp-hero-actions">
                <a class="bp-btn bp-btn--ghost-hero" href="{{ route('buyer.reports.distribution', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-chart-bar" aria-hidden="true"></i> Relatório</a>
                <a class="bp-btn bp-btn--accent" href="{{ route('buyer.requests.create', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-plus" aria-hidden="true"></i> Nova solicitação</a>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Unidades</span><strong>{{ $customers->count() }}</strong></div>
            <div class="bp-hero-kpi"><span>Solicitações</span><strong>{{ $buyerRequests->count() }}</strong></div>
            <div class="bp-hero-kpi"><span>Faturamentos</span><strong>{{ $projectBillings->count() }}</strong></div>
            <div class="bp-hero-kpi"><span>Limite por pedido</span><strong>{{ $limitEnabled ? 'Ativo' : 'Aviso' }}</strong></div>
        </div>
    </header>

    <div class="bp-grid-2">
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-clipboard-text" aria-hidden="true"></i> Solicitações enviadas</h2></div>
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead><tr><th>Pedido</th><th>Unidade</th><th>Status</th><th>Data</th></tr></thead>
                    <tbody>
                    @forelse($buyerRequests as $req)
                        <tr>
                            <td><a style="color:var(--bp-primary);font-weight:800" href="{{ route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req]) }}">#{{ $req->id }}</a></td>
                            <td>{{ $req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades') }}</td>
                            <td><span class="bp-badge is-info">{{ $req->statusLabel() }}</span></td>
                            <td>{{ $req->created_at?->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color:var(--bp-muted)">Nenhuma solicitação enviada ainda.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="bp-panel">
            <div class="bp-panel-head">
                <h2><i class="ph-fill ph-receipt" aria-hidden="true"></i> Faturamentos deste projeto</h2>
                <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.76rem" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug, 'project_id' => $project->id]) }}">Ver todos</a>
            </div>
            @forelse($projectBillings as $billing)
                <a class="bp-item" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                    <div><strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong><small>{{ $billing->issued_at?->format('d/m/Y') }} · {{ $billing->customer?->trade_name ?: ($billing->customer?->name ?: 'Consolidado') }}</small></div>
                    <strong style="font-variant-numeric:tabular-nums">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</strong>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.86rem">Nenhum faturamento emitido para este projeto ainda.</p>
            @endforelse
        </section>
    </div>

    <section class="bp-panel">
        <div class="bp-panel-head">
            <div><h2><i class="ph-fill ph-truck" aria-hidden="true"></i> Distribuições registradas</h2><p>Comparativo entre quantidade solicitada e distribuída.</p></div>
            <a class="bp-btn" href="{{ route('buyer.reports.export', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-download-simple" aria-hidden="true"></i> Exportar CSV</a>
        </div>
        <div class="bp-table-wrap">
            <table class="bp-table">
                <thead><tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Valor total</th></tr></thead>
                <tbody>
                @forelse($reportRows as $row)
                    <tr>
                        <td>{{ $row['customer']?->trade_name ?: $row['customer']?->name }}</td>
                        <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
                        <td class="bp-num">{{ number_format($row['requested_quantity'], 3, ',', '.') }}</td>
                        <td class="bp-num">{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</td>
                        <td class="bp-num">R$ {{ number_format((float) $row['total_value'], 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="color:var(--bp-muted)">Nenhuma distribuição aprovada ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="bp-panel">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-sliders-horizontal" aria-hidden="true"></i> Configuração de limites do projeto</h2>
                <p>Alterações propostas aqui passam por aprovação do administrador ou tesoureiro da organização.</p>
            </div>
            @if($canProposeLimits)
                <span class="bp-badge is-success">Autorizado a propor</span>
            @else
                <span class="bp-badge is-warning">Somente leitura</span>
            @endif
        </div>

        @if($canProposeLimits)
            <form method="post" action="{{ route('buyer.limit-requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" class="grid gap-3">
                @csrf
                <div class="bp-grid-2">
                    <label class="grid gap-1 text-xs font-bold" style="color:var(--bp-muted)">Regra de limite por pedido
                        <select class="bp-input" name="proposed_enforce_request_limits" data-campo-select data-campo-label="Regra de limite">
                            <option value="1" @selected($limitEnabled)>Bloquear excedentes (ativo)</option>
                            <option value="0" @selected(!$limitEnabled)>Apenas avisar</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold" style="color:var(--bp-muted)">Teto financeiro sugerido (R$, opcional)
                        <input class="bp-input" type="number" step="0.01" min="0" name="proposed_financial_limit" value="{{ old('proposed_financial_limit', $project->total_value) }}" placeholder="Ex.: 25000.00">
                    </label>
                </div>

                @if($projectDemands->isNotEmpty())
                    <div class="bp-table-wrap">
                        <table class="bp-table">
                            <thead><tr><th>Produto</th><th>Unidade</th><th class="bp-num">Atual</th><th class="bp-num">Novo limite proposto</th></tr></thead>
                            <tbody>
                                @foreach($projectDemands as $idx => $demand)
                                    <tr>
                                        <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="$demand->product?->name" :size="22" /> {{ $demand->product?->name }}</span></td>
                                        <td>{{ $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades') }}</td>
                                        <td class="bp-num">{{ number_format((float) $demand->target_quantity, 3, ',', '.') }} {{ $demand->product?->unit }}</td>
                                        <td class="bp-num" style="width:160px">
                                            <input type="hidden" name="items[{{ $idx }}][demand_id]" value="{{ $demand->id }}">
                                            <input class="bp-input" type="number" step="0.001" min="0" name="items[{{ $idx }}][quantity]" placeholder="Manter" style="min-height:36px;text-align:right">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <label class="grid gap-1 text-xs font-bold" style="color:var(--bp-muted)">Justificativa para aprovação
                    <textarea class="bp-input" name="justification" required minlength="5" maxlength="1500" placeholder="Explique o motivo do ajuste de limite...">{{ old('justification') }}</textarea>
                </label>

                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="bp-btn bp-btn--primary"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Enviar proposta para aprovação</button>
                </div>
            </form>
        @else
            <p style="color:var(--bp-muted);font-size:.86rem">Para propor ajustes nos limites deste projeto, solicite a liberação ao administrador ou tesoureiro da organização.</p>
        @endif

        @if($limitRequests->isNotEmpty())
            <div style="border-top:1px solid var(--bp-line);padding-top:.85rem;display:grid;gap:.5rem">
                <strong style="font-size:.86rem">Histórico de propostas</strong>
                @foreach($limitRequests as $lr)
                    <div class="bp-item">
                        <div>
                            <strong>Proposta #{{ $lr->id }} · {{ $lr->created_at?->format('d/m/Y H:i') }}</strong>
                            <small>{{ $lr->justification }} @if($lr->review_notes) · Resposta: {{ $lr->review_notes }} @endif</small>
                        </div>
                        <span class="bp-badge is-{{ $lr->statusTone() }}">{{ $lr->statusLabel() }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>
@endsection
