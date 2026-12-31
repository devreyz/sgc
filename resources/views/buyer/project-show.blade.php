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
                <a class="bp-btn bp-btn--ghost-hero bp-hero-back" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Projetos</a>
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
            <div class="bp-desktop-table">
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
            </div>
            <div class="bp-dist-cards">
                @forelse($buyerRequests as $req)
                    <a class="bp-item" href="{{ route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req]) }}">
                        <div class="min-w-0">
                            <strong>Pedido #{{ $req->id }}</strong>
                            <small>{{ $req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades') }} · {{ $req->created_at?->format('d/m/Y') }}</small>
                        </div>
                        <span class="bp-badge is-info">{{ $req->statusLabel() }}</span>
                    </a>
                @empty
                    <div class="bp-empty">
                        <i class="ph-duotone ph-clipboard-text" aria-hidden="true"></i>
                        <strong>Nenhuma solicitação enviada</strong>
                    </div>
                @endforelse
            </div>
        </section>

        <section class="bp-panel">
            <div class="bp-panel-head">
                <h2><i class="ph-fill ph-receipt" aria-hidden="true"></i> Faturamentos deste projeto</h2>
                <a class="bp-btn bp-btn--sm" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug, 'project_id' => $project->id]) }}">Ver todos</a>
            </div>
            @forelse($projectBillings as $billing)
                <a class="bp-item" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                    <div class="min-w-0"><strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong><small>{{ $billing->issued_at?->format('d/m/Y') }} · {{ $billing->customer?->trade_name ?: ($billing->customer?->name ?: 'Consolidado') }}</small></div>
                    <span class="bp-item-amount">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</span>
                </a>
            @empty
                <div class="bp-empty">
                    <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                    <strong>Nenhum faturamento emitido</strong>
                    <span>Os faturamentos deste projeto aparecerão aqui assim que forem enviados.</span>
                </div>
            @endforelse
        </section>
    </div>

    <section class="bp-panel">
        <div class="bp-panel-head">
            <div><h2><i class="ph-fill ph-truck" aria-hidden="true"></i> Distribuições registradas</h2><p>Comparativo entre quantidade solicitada e distribuída.</p></div>
            <a class="bp-btn bp-btn--sm" data-sgc-export href="{{ route('buyer.reports.export', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-download-simple" aria-hidden="true"></i> Exportar CSV</a>
        </div>
        <div class="bp-desktop-table">
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead><tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Valor total</th></tr></thead>
                    <tbody>
                    @forelse($reportRows as $row)
                        <tr>
                            <td>{{ $row['customer']?->trade_name ?: $row['customer']?->name }}</td>
                            <td><span class="bp-inline-product"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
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
        </div>
        <div class="bp-dist-cards">
            @forelse($reportRows as $row)
                <article class="bp-dist-card">
                    <div class="bp-dist-card-top">
                        <div class="bp-dist-product">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ $row['product']?->name }}</strong>
                                <small>{{ $row['customer']?->trade_name ?: $row['customer']?->name }}</small>
                            </div>
                        </div>
                        <div class="bp-dist-value">R$ {{ number_format((float) $row['total_value'], 2, ',', '.') }}</div>
                    </div>
                    <div class="bp-dist-meta">
                        <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                        <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                    </div>
                </article>
            @empty
                <div class="bp-empty">
                    <i class="ph-duotone ph-truck" aria-hidden="true"></i>
                    <strong>Nenhuma distribuição aprovada ainda</strong>
                </div>
            @endforelse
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
            <form method="post" action="{{ route('buyer.limit-requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" class="bp-form-grid">
                @csrf
                <div class="bp-grid-2">
                    <label class="bp-field">
                        <span>Regra de limite por pedido</span>
                        <select class="bp-input" name="proposed_enforce_request_limits" data-campo-select data-campo-label="Regra de limite">
                            <option value="1" @selected($limitEnabled)>Bloquear excedentes (ativo)</option>
                            <option value="0" @selected(!$limitEnabled)>Apenas avisar</option>
                        </select>
                    </label>
                    <label class="bp-field">
                        <span>Teto financeiro sugerido (R$, opcional)</span>
                        <input class="bp-input" type="number" step="0.01" min="0" name="proposed_financial_limit" value="{{ old('proposed_financial_limit', $project->total_value) }}" placeholder="Ex.: 25000.00">
                    </label>
                </div>

                @if($projectDemands->isNotEmpty())
                    <div class="bp-desktop-table">
                        <div class="bp-table-wrap">
                            <table class="bp-table">
                                <thead><tr><th>Produto</th><th>Unidade</th><th class="bp-num">Atual</th><th class="bp-num">Novo limite proposto</th></tr></thead>
                                <tbody>
                                    @foreach($projectDemands as $idx => $demand)
                                        <tr>
                                            <td><span class="bp-inline-product"><x-campo-product-icon :name="$demand->product?->name" :size="22" /> {{ $demand->product?->name }}</span></td>
                                            <td>{{ $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades') }}</td>
                                            <td class="bp-num">{{ number_format((float) $demand->target_quantity, 3, ',', '.') }} {{ $demand->product?->unit }}</td>
                                            <td class="bp-num" style="width:160px">
                                                <input type="hidden" name="items[{{ $idx }}][demand_id]" value="{{ $demand->id }}">
                                                <input class="bp-input" type="number" step="0.001" min="0" name="items[{{ $idx }}][quantity]" data-limit-input="{{ $idx }}" placeholder="Manter" style="min-height:36px;text-align:right">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="bp-dist-cards">
                        @foreach($projectDemands as $idx => $demand)
                            <div class="bp-dist-card">
                                <div class="bp-dist-card-top">
                                    <div class="bp-dist-product">
                                        <x-campo-product-icon :name="$demand->product?->name" :size="26" />
                                        <div class="min-w-0">
                                            <strong>{{ $demand->product?->name }}</strong>
                                            <small>{{ $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades') }} · Atual: {{ number_format((float) $demand->target_quantity, 3, ',', '.') }} {{ $demand->product?->unit }}</small>
                                        </div>
                                    </div>
                                </div>
                                <input class="bp-input" type="number" step="0.001" min="0" placeholder="Novo limite (deixe em branco para manter)" data-mobile-limit-input="{{ $idx }}">
                            </div>
                        @endforeach
                    </div>
                @endif

                <label class="bp-field">
                    <span>Justificativa para aprovação</span>
                    <textarea class="bp-input" name="justification" required minlength="5" maxlength="1500" placeholder="Explique o motivo do ajuste de limite...">{{ old('justification') }}</textarea>
                </label>

                <div class="bp-row-end">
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

    <section class="bp-panel" id="unidades-recebedoras">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-users-three" aria-hidden="true"></i> Unidades recebedoras e conferências</h2>
                <p>Autorize escolas/unidades a preencherem o que foi entregue e a solicitarem conferências ou correções.</p>
            </div>
            @if($canManageUnits)
                <button type="button" class="bp-btn bp-btn--primary" data-buyer-open-modal="proj-unit-auth-modal">
                    <i class="ph ph-user-plus" aria-hidden="true"></i> Autorizar unidade
                </button>
            @endif
        </div>

        @if(session('unit_checkin_url'))
            <div class="bp-copy-row">
                <code>{{ session('unit_checkin_url') }}</code>
                <button type="button" class="bp-btn bp-btn--primary" style="min-height:34px;padding:0 12px;font-size:.78rem" data-copy-link="{{ session('unit_checkin_url') }}">
                    <i class="ph ph-copy" aria-hidden="true"></i> Copiar link
                </button>
            </div>
        @endif

        @if($unitAuthorizations->isNotEmpty())
            <div style="display:grid;gap:.45rem">
                @foreach($unitAuthorizations as $ua)
                    @php $uaUrl = route('buyer.unit-checkin.show', ['tenant' => $tenantSlug, 'token' => $ua->token]); @endphp
                    <div class="bp-item" style="flex-wrap:wrap">
                        <div class="min-w-0">
                            <strong>{{ $ua->customer?->trade_name ?: $ua->customer?->name }} — {{ $ua->authorized_name }}</strong>
                            <small>
                                @if($ua->can_record_deliveries)Preencher entregas @endif
                                @if($ua->can_record_deliveries && $ua->can_request_conference)· @endif
                                @if($ua->can_request_conference)Conferência/correção @endif
                            </small>
                        </div>
                        <div style="display:flex;gap:.4rem">
                            <button type="button" class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.76rem" data-copy-link="{{ $uaUrl }}"><i class="ph ph-copy" aria-hidden="true"></i> Link</button>
                            @if($canManageUnits)
                                <form method="POST" action="{{ route('buyer.unit-authorizations.revoke', ['tenant' => $tenantSlug, 'unitAuthorization' => $ua->id]) }}">
                                    @csrf
                                    <button type="submit" class="bp-btn bp-btn--danger" style="min-height:34px;padding:0 10px;font-size:.76rem">Revogar</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p style="margin:0;color:var(--bp-muted);font-size:.84rem">Nenhuma unidade recebedora autorizada ainda.</p>
        @endif

        @if($deliveryConferences->isNotEmpty())
            <div style="display:grid;gap:.45rem;padding-top:.55rem;border-top:1px solid var(--bp-line)">
                <strong style="font-size:.84rem">Últimas conferências enviadas</strong>
                @foreach($deliveryConferences as $conf)
                    <div class="bp-item">
                        <div class="min-w-0">
                            <strong>{{ $conf->kindLabel() }} · {{ $conf->customer?->trade_name ?: $conf->customer?->name }}</strong>
                            <small>Por {{ $conf->submitted_by_name }} · {{ $conf->created_at?->format('d/m/Y H:i') }}@if($conf->review_notes) · Retorno: {{ $conf->review_notes }}@endif</small>
                        </div>
                        <span class="bp-badge is-{{ $conf->statusTone() }}">{{ $conf->statusLabel() }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>

@if($canManageUnits)
    <x-campo-modal id="proj-unit-auth-modal" title="Autorizar unidade recebedora" subtitle="Crie um link de conferência para uma unidade deste projeto." icon="ph-user-plus" variant="sheet" size="sm">
        <form id="proj-unit-auth-form" method="POST" action="{{ route('buyer.unit-authorizations.store', ['tenant' => $tenantSlug]) }}" style="display:grid;gap:.75rem">
            @csrf
            <input type="hidden" name="sales_project_id" value="{{ $project->id }}">
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Unidade recebedora
                <select name="customer_id" required style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->trade_name ?: $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Nome do responsável
                <input type="text" name="authorized_name" required maxlength="160" placeholder="Ex.: João (Coordenador)" style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
            </label>
            <label style="display:flex;align-items:center;gap:.5rem;font-size:.82rem;font-weight:650">
                <input type="checkbox" name="can_record_deliveries" value="1" checked> Permitir preencher o que foi entregue
            </label>
            <label style="display:flex;align-items:center;gap:.5rem;font-size:.82rem;font-weight:650">
                <input type="checkbox" name="can_request_conference" value="1" checked> Permitir solicitar conferência / correção
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="proj-unit-auth-form">Gerar link</button>
        </x-slot:footer>
    </x-campo-modal>
@endif

@push('scripts')
<script>
document.querySelectorAll('[data-buyer-open-modal]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const modal = document.getElementById(btn.dataset.buyerOpenModal);
        if (!modal) return;
        if (window.SgcOverlayManager?.open) window.SgcOverlayManager.open(modal);
        else { modal.hidden = false; modal.setAttribute('aria-hidden', 'false'); }
    });
});
document.querySelectorAll('[data-mobile-limit-input]').forEach((mobileInput) => {
    const idx = mobileInput.dataset.mobileLimitInput;
    const desktopInput = document.querySelector(`[data-limit-input="${idx}"]`);
    if (!desktopInput) return;
    mobileInput.addEventListener('input', () => { desktopInput.value = mobileInput.value; });
    desktopInput.addEventListener('input', () => { mobileInput.value = desktopInput.value; });
});
document.querySelectorAll('[data-copy-link]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const url = btn.dataset.copyLink;
        try {
            await navigator.clipboard.writeText(url);
            const prev = btn.innerHTML;
            btn.innerHTML = '<i class="ph ph-check" aria-hidden="true"></i> Copiado!';
            setTimeout(() => { btn.innerHTML = prev; }, 2000);
        } catch { window.prompt('Copie o link:', url); }
    });
});
</script>
@endpush
@endsection
