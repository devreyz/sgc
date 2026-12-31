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
<main class="cx-page buyer-page">
    @if(session('success'))
        <div class="cx-alert cx-tone-success" role="status"><i class="ph-duotone ph-check-circle" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="cx-alert cx-tone-danger" role="alert"><i class="ph-duotone ph-warning-circle" aria-hidden="true"></i> {{ $errors->first() }}</div>
    @endif

    <x-campo.hero
        :back-url="route('buyer.projects', ['tenant' => $tenantSlug])"
        back-label="Projetos"
        :title="$project->title"
        :subtitle="$customers->count().' unidade(s) vinculada(s) · '.($project->start_date?->format('d/m/Y') ?: '—').' a '.($project->end_date?->format('d/m/Y') ?: '—')"
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('buyer.reports.distribution', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                <i class="ph-duotone ph-chart-bar" aria-hidden="true"></i>
                <span>Relatório</span>
            </a>
            <a class="cx-hero-pill cx-hero-pill--accent" href="{{ route('buyer.requests.create', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                <i class="ph ph-plus" aria-hidden="true"></i>
                <span>Nova solicitação</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Unidades" :value="$customers->count()" icon="buildings" tone="emerald" />
        <x-campo.stat label="Solicitações" :value="$buyerRequests->count()" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Faturamentos" :value="$projectBillings->count()" icon="receipt" tone="success" :href="route('buyer.billings.index', ['tenant' => $tenantSlug, 'project_id' => $project->id])" />
        <x-campo.stat label="Limite por pedido" :value="$limitEnabled ? 'Ativo' : 'Aviso'" icon="sliders-horizontal" :tone="$limitEnabled ? 'warning' : 'neutral'" />
    </x-campo.stat-strip>

    <div class="cx-grid-2">
        <x-campo.card title="Solicitações enviadas" subtitle="Pedidos registrados para este projeto." icon="clipboard-text" tone="info">
            <div class="cx-desktop-table">
                <div class="bp-table-wrap">
                    <table class="bp-table">
                        <thead><tr><th>Pedido</th><th>Unidade</th><th>Status</th><th>Data</th></tr></thead>
                        <tbody>
                        @forelse($buyerRequests as $req)
                            <tr>
                                <td><a style="color:var(--bp-primary);font-weight:800" href="{{ route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req]) }}">#{{ $req->id }}</a></td>
                                <td>{{ $req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades') }}</td>
                                <td><x-campo.pill tone="info">{{ $req->statusLabel() }}</x-campo.pill></td>
                                <td>{{ $req->created_at?->format('d/m/Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="color:var(--bp-muted)">Nenhuma solicitação enviada ainda.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="cx-mobile-cards">
                <div class="cx-list">
                    @forelse($buyerRequests as $req)
                        <x-campo.row
                            :href="route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req])"
                            icon="clipboard-text"
                            tone="info"
                            :title="'Pedido #'.$req->id"
                            :meta="($req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades')).' · '.$req->created_at?->format('d/m/Y')"
                        >
                            <x-campo.pill tone="info">{{ $req->statusLabel() }}</x-campo.pill>
                        </x-campo.row>
                    @empty
                        <x-campo.empty icon="clipboard-text" title="Nenhuma solicitação enviada" />
                    @endforelse
                </div>
            </div>
        </x-campo.card>

        <x-campo.card title="Faturamentos deste projeto" subtitle="Cobranças emitidas vinculadas a este projeto." icon="receipt" tone="success">
            <x-slot:actions>
                <a class="cx-btn cx-btn--sm" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug, 'project_id' => $project->id]) }}">Ver todos</a>
            </x-slot:actions>
            <div class="cx-list">
                @forelse($projectBillings as $billing)
                    <x-campo.row
                        :href="route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id])"
                        icon="receipt"
                        tone="success"
                        :title="$billing->formatted_number ?? ('Fatura #'.$billing->id)"
                        :meta="collect([$billing->issued_at?->format('d/m/Y'), $billing->customer?->trade_name ?: ($billing->customer?->name ?: 'Consolidado')])->filter()->implode(' · ')"
                    >
                        <span class="cx-row-value">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</span>
                    </x-campo.row>
                @empty
                    <x-campo.empty icon="receipt" title="Nenhum faturamento emitido" text="Os faturamentos deste projeto aparecerão aqui assim que forem enviados." />
                @endforelse
            </div>
        </x-campo.card>
    </div>

    <x-campo.card title="Distribuições registradas" subtitle="Comparativo entre quantidade solicitada e distribuída." icon="truck" tone="emerald">
        <x-slot:actions>
            <a class="cx-btn cx-btn--sm" data-sgc-export href="{{ route('buyer.reports.export', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                <i class="ph ph-download-simple" aria-hidden="true"></i> Exportar CSV
            </a>
        </x-slot:actions>

        <div class="cx-desktop-table">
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
                            <td class="bp-num"><strong>R$ {{ number_format((float) $row['total_value'], 2, ',', '.') }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="color:var(--bp-muted)">Nenhuma distribuição aprovada ainda.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="cx-mobile-cards">
            @forelse($reportRows as $row)
                <article class="cx-mcard">
                    <div class="cx-mcard-head">
                        <div class="bp-inline-product min-w-0">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ $row['product']?->name }}</strong>
                                <small>{{ $row['customer']?->trade_name ?: $row['customer']?->name }}</small>
                            </div>
                        </div>
                        <span class="cx-row-value">R$ {{ number_format((float) $row['total_value'], 2, ',', '.') }}</span>
                    </div>
                    <div class="cx-mcard-meta">
                        <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                        <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                    </div>
                </article>
            @empty
                <x-campo.empty icon="truck" title="Nenhuma distribuição aprovada ainda" />
            @endforelse
        </div>
    </x-campo.card>

    <x-campo.card title="Configuração de limites do projeto" subtitle="Alterações propostas aqui passam por aprovação do administrador ou tesoureiro da organização." icon="sliders-horizontal" tone="warning">
        <x-slot:actions>
            @if($canProposeLimits)
                <x-campo.pill tone="success" dot>Autorizado a propor</x-campo.pill>
            @else
                <x-campo.pill tone="warning" dot>Somente leitura</x-campo.pill>
            @endif
        </x-slot:actions>

        @if($canProposeLimits)
            <form method="post" action="{{ route('buyer.limit-requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" class="cx-card-body">
                @csrf
                <div class="cx-grid-2">
                    <label class="cx-field">
                        <span>Regra de limite por pedido</span>
                        <select class="cx-input" name="proposed_enforce_request_limits" data-campo-select data-campo-label="Regra de limite">
                            <option value="1" @selected($limitEnabled)>Bloquear excedentes (ativo)</option>
                            <option value="0" @selected(!$limitEnabled)>Apenas avisar</option>
                        </select>
                    </label>
                    <label class="cx-field">
                        <span>Teto financeiro sugerido (R$, opcional)</span>
                        <input class="cx-input" type="number" step="0.01" min="0" name="proposed_financial_limit" value="{{ old('proposed_financial_limit', $project->total_value) }}" placeholder="Ex.: 25000.00">
                    </label>
                </div>

                @if($projectDemands->isNotEmpty())
                    <div class="cx-desktop-table">
                        <div class="bp-table-wrap">
                            <table class="bp-table">
                                <thead><tr><th>Produto</th><th>Unidade</th><th class="bp-num">Atual</th><th class="bp-num">Novo limite proposto</th></tr></thead>
                                <tbody>
                                    @foreach($projectDemands as $idx => $demand)
                                        <tr>
                                            <td><span class="bp-inline-product"><x-campo-product-icon :name="$demand->product?->name" :size="22" /> {{ $demand->product?->name }}</span></td>
                                            <td>{{ $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades') }}</td>
                                            <td class="bp-num">{{ number_format((float) $demand->target_quantity, 3, ',', '.') }} {{ $demand->product?->unit }}</td>
                                            <td class="bp-num" style="width:170px">
                                                <input type="hidden" name="items[{{ $idx }}][demand_id]" value="{{ $demand->id }}">
                                                <input class="cx-input" type="number" step="0.001" min="0" name="items[{{ $idx }}][quantity]" data-limit-input="{{ $idx }}" placeholder="Manter" style="min-height:36px;text-align:right">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="cx-mobile-cards">
                        @foreach($projectDemands as $idx => $demand)
                            <div class="cx-mcard">
                                <div class="cx-mcard-head">
                                    <div class="bp-inline-product min-w-0">
                                        <x-campo-product-icon :name="$demand->product?->name" :size="26" />
                                        <div class="min-w-0">
                                            <strong>{{ $demand->product?->name }}</strong>
                                            <small>{{ $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades') }} · Atual: {{ number_format((float) $demand->target_quantity, 3, ',', '.') }} {{ $demand->product?->unit }}</small>
                                        </div>
                                    </div>
                                </div>
                                <input class="cx-input" type="number" step="0.001" min="0" placeholder="Novo limite (deixe em branco para manter)" data-mobile-limit-input="{{ $idx }}">
                            </div>
                        @endforeach
                    </div>
                @endif

                <label class="cx-field">
                    <span>Justificativa para aprovação</span>
                    <textarea class="cx-input" name="justification" required minlength="5" maxlength="1500" placeholder="Explique o motivo do ajuste de limite...">{{ old('justification') }}</textarea>
                </label>

                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Enviar proposta para aprovação
                    </button>
                </div>
            </form>
        @else
            <x-campo.empty icon="lock" title="Edição restrita" text="Para propor ajustes nos limites deste projeto, solicite a liberação ao administrador ou tesoureiro da organização." />
        @endif

        @if($limitRequests->isNotEmpty())
            <div class="bp-section-sep">
                <strong style="font-size:.86rem">Histórico de propostas</strong>
                <div class="cx-list">
                    @foreach($limitRequests as $lr)
                        <x-campo.row
                            icon="clock-counter-clockwise"
                            :tone="$lr->statusTone() === 'success' ? 'success' : ($lr->statusTone() === 'danger' ? 'danger' : 'warning')"
                            :title="'Proposta #'.$lr->id.' · '.$lr->created_at?->format('d/m/Y H:i')"
                            :meta="$lr->justification . ($lr->review_notes ? ' · Resposta: '.$lr->review_notes : '')"
                        >
                            <x-campo.pill :tone="$lr->statusTone()">{{ $lr->statusLabel() }}</x-campo.pill>
                        </x-campo.row>
                    @endforeach
                </div>
            </div>
        @endif
    </x-campo.card>

    @if($deliveryConferences->isNotEmpty())
        <x-campo.card title="Conferências enviadas" subtitle="Histórico de conferências e solicitações de revisão registradas." icon="checks" tone="info">
            <div class="cx-list">
                @foreach($deliveryConferences as $conf)
                    <x-campo.row
                        icon="check-square-offset"
                        :tone="$conf->statusTone()"
                        :title="$conf->kindLabel().' · '.($conf->customer?->trade_name ?: $conf->customer?->name)"
                        :meta="'Por '.$conf->submitted_by_name.' · '.$conf->created_at?->format('d/m/Y H:i').($conf->review_notes ? ' · Retorno: '.$conf->review_notes : '')"
                    >
                        <x-campo.pill :tone="$conf->statusTone()">{{ $conf->statusLabel() }}</x-campo.pill>
                    </x-campo.row>
                @endforeach
            </div>
        </x-campo.card>
    @endif
</main>

@push('scripts')
<script>
document.querySelectorAll('[data-mobile-limit-input]').forEach((mobileInput) => {
    const idx = mobileInput.dataset.mobileLimitInput;
    const desktopInput = document.querySelector(`[data-limit-input="${idx}"]`);
    if (!desktopInput) return;
    mobileInput.addEventListener('input', () => { desktopInput.value = mobileInput.value; });
    desktopInput.addEventListener('input', () => { mobileInput.value = desktopInput.value; });
});
</script>
@endpush
@endsection
