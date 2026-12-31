@extends('layouts.campo')

@section('title', 'Faturamentos')
@section('page-title', 'Faturamentos')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'billings', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-receipt" aria-hidden="true"></i> Financeiro da compradora</span>
                <h1>Faturamentos emitidos</h1>
                <p>Consulte cobranças, distribuições, envie documentos/notas para revisão e acompanhe pagamentos.</p>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Documentos</span><strong>{{ $stats['count'] }}</strong></div>
            <div class="bp-hero-kpi"><span>Total líquido</span><strong>R$ {{ number_format($stats['total_net'], 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Pago</span><strong>R$ {{ number_format($stats['total_paid'], 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Em aberto</span><strong>R$ {{ number_format($stats['total_open'], 2, ',', '.') }}</strong></div>
        </div>
    </header>

    <section class="bp-panel">
        <form method="get" class="flex flex-wrap gap-2 items-end">
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[180px]" style="color:var(--bp-muted)">Buscar
                <input class="bp-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Número ou projeto...">
            </label>
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[165px]" style="color:var(--bp-muted)">Projeto
                <select class="bp-input" name="project_id" data-campo-select data-campo-label="Projeto">
                    <option value="">Todos os projetos</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" @selected($projectFilter === (int) $p->id)>{{ $p->title }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[160px]" style="color:var(--bp-muted)">Status
                <select class="bp-input" name="status" data-campo-select data-campo-label="Status">
                    <option value="">Todos</option>
                    <option value="draft" @selected($statusFilter === 'draft')>Rascunho</option>
                    <option value="pending_payment" @selected($statusFilter === 'pending_payment')>Aguardando pagamento</option>
                    <option value="partially_paid" @selected($statusFilter === 'partially_paid')>Parcialmente pago</option>
                    <option value="paid" @selected($statusFilter === 'paid')>Pago</option>
                </select>
            </label>
            <button type="submit" class="bp-btn bp-btn--primary"><i class="ph ph-funnel" aria-hidden="true"></i> Filtrar</button>
        </form>

        <div class="bp-grid-cards">
            @forelse($billings as $billing)
                @php
                    $statusVal = is_object($billing->status) ? $billing->status->value : (string) $billing->status;
                    $statusLabel = is_object($billing->status) && method_exists($billing->status, 'getLabel') ? $billing->status->getLabel() : ucfirst($statusVal);
                    $tone = match ($statusVal) {
                        'paid' => 'success',
                        'partially_paid', 'draft' => 'warning',
                        default => 'info',
                    };
                    $net = (float) $billing->total_net;
                    $paid = (float) $billing->amount_paid;
                    $pct = $net > 0 ? min(100, (int) round(($paid / $net) * 100)) : 0;
                    $distCount = (int) ($billing->billing_distributions_count ?: count($billing->delivery_ids ?? []));
                    $docCount = (int) ($billing->documents_count ?? 0);
                    $authRound = $billing->latestAuthorizationRound;
                @endphp
                <a class="bp-item" style="flex-direction:column;align-items:stretch;gap:.6rem" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                    <div style="display:flex;justify-content:space-between;gap:.6rem;align-items:flex-start">
                        <div class="min-w-0">
                            <strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong>
                            <small>{{ $billing->project?->title }} · {{ $billing->issued_at?->format('d/m/Y') }}</small>
                        </div>
                        <span class="bp-badge is-{{ $tone }}">{{ $statusLabel }}</span>
                    </div>

                    <div class="bp-meta-strip">
                        <span class="bp-meta-chip"><i class="ph ph-package" aria-hidden="true"></i> {{ $distCount }} dist.</span>
                        <span class="bp-meta-chip"><i class="ph ph-paperclip" aria-hidden="true"></i> {{ $docCount }} doc.</span>
                        @if($authRound)
                            <span class="bp-badge is-{{ $authRound->status->value === 'authorized' ? 'success' : ($authRound->status->value === 'sent' ? 'warning' : 'danger') }}">{{ $authRound->status->label() }}</span>
                        @endif
                    </div>

                    @if($net > 0 && $statusVal !== 'draft')
                        <div class="bp-progress">
                            <div class="bp-progress-meta"><span>Pago: R$ {{ number_format($paid, 2, ',', '.') }}</span><strong>{{ $pct }}%</strong></div>
                            <div class="bp-progress-track"><span class="bp-progress-fill" style="width:{{ $pct }}%"></span></div>
                        </div>
                    @endif

                    <div style="display:flex;justify-content:space-between;align-items:baseline;padding-top:.45rem;border-top:1px solid var(--bp-line);font-size:.82rem">
                        <span style="color:var(--bp-muted)">{{ $billing->customer?->trade_name ?: ($billing->customer?->name ?: 'Consolidado') }}</span>
                        <strong style="font-size:1rem;font-variant-numeric:tabular-nums">R$ {{ number_format($net, 2, ',', '.') }}</strong>
                    </div>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.88rem">Nenhum faturamento encontrado para esta organização.</p>
            @endforelse
        </div>
        {{ $billings->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
