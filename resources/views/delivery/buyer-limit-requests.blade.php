@extends('layouts.campo')

@section('title', 'Aprovações de limites (Compradores)')
@section('page-title', 'Limites de compradores')

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bp-alert is-danger">{{ $errors->first() }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-shield-check" aria-hidden="true"></i> Governança · {{ $tenant->name }}</span>
                <h1>Limites de organizações compradoras</h1>
                <p>Libere quem pode propor ajustes e aprove ou recuse cada solicitação com histórico auditável.</p>
            </div>
        </div>
    </header>

    <section class="bp-panel">
        <div class="bp-panel-head"><h2><i class="ph-fill ph-clock-countdown" aria-hidden="true"></i> Propostas recebidas</h2></div>
        @forelse($limitRequests as $lr)
            <article class="bp-item" style="flex-direction:column;align-items:stretch;gap:.75rem">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.6rem;align-items:flex-start">
                    <div>
                        <strong>{{ $lr->organization?->name }} · {{ $lr->project?->title }}</strong>
                        <small>Enviada por {{ $lr->requester?->name ?: 'Representante' }} em {{ $lr->created_at?->format('d/m/Y H:i') }}</small>
                    </div>
                    <span class="bp-badge is-{{ $lr->statusTone() }}">{{ $lr->statusLabel() }}</span>
                </div>
                <div style="font-size:.86rem;color:var(--bp-text)">
                    <strong>Justificativa:</strong> {{ $lr->justification }}
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;font-size:.8rem">
                    @if($lr->proposed_enforce_request_limits !== null)
                        <span class="bp-badge">Regra: {{ $lr->proposed_enforce_request_limits ? 'Bloquear excedentes' : 'Apenas avisar' }}</span>
                    @endif
                    @if($lr->proposed_financial_limit !== null)
                        <span class="bp-badge">Teto proposto: R$ {{ number_format((float) $lr->proposed_financial_limit, 2, ',', '.') }}</span>
                    @endif
                </div>
                @if(!empty($lr->proposed_items))
                    <div class="bp-table-wrap">
                        <table class="bp-table">
                            <thead><tr><th>Produto</th><th>Unidade</th><th class="bp-num">Atual</th><th class="bp-num">Proposto</th></tr></thead>
                            <tbody>
                                @foreach($lr->proposed_items as $pi)
                                    <tr>
                                        <td>{{ $pi['product_name'] ?? 'Produto' }}</td>
                                        <td>{{ $pi['customer_name'] ?? 'Todas' }}</td>
                                        <td class="bp-num">{{ number_format((float) ($pi['current_quantity'] ?? 0), 3, ',', '.') }} {{ $pi['unit'] ?? '' }}</td>
                                        <td class="bp-num"><strong>{{ number_format((float) ($pi['proposed_quantity'] ?? 0), 3, ',', '.') }} {{ $pi['unit'] ?? '' }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if($lr->status === \App\Models\BuyerProjectLimitRequest::STATUS_PENDING)
                    <form method="post" action="{{ route('delivery.buyer-limit-requests.review', [$tenant, $lr->id]) }}" style="display:grid;gap:.6rem;padding-top:.6rem;border-top:1px solid var(--bp-line)">
                        @csrf
                        <input class="bp-input" name="review_notes" placeholder="Observação ou motivo da decisão (opcional)">
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;justify-content:flex-end">
                            <button type="submit" name="decision" value="rejected" class="bp-btn bp-btn--danger"><i class="ph ph-x" aria-hidden="true"></i> Recusar</button>
                            <button type="submit" name="decision" value="approved" class="bp-btn bp-btn--primary"><i class="ph ph-check" aria-hidden="true"></i> Aprovar e aplicar</button>
                        </div>
                    </form>
                @elseif($lr->review_notes)
                    <small style="color:var(--bp-muted)">Resposta ({{ $lr->reviewer?->name }}): {{ $lr->review_notes }}</small>
                @endif
            </article>
        @empty
            <p style="color:var(--bp-muted);font-size:.86rem">Nenhuma proposta de limite recebida até o momento.</p>
        @endforelse
        @if(method_exists($limitRequests, 'links')){{ $limitRequests->links('vendor.pagination.bento') }}@endif
    </section>

    <section class="bp-panel">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-key" aria-hidden="true"></i> Autorização por projeto e compradora</h2>
                <p>Defina quais organizações compradoras podem enviar propostas de ajuste de limite.</p>
            </div>
        </div>
        <div class="bp-table-wrap">
            <table class="bp-table">
                <thead><tr><th>Projeto</th><th>Organização compradora</th><th>Propostas de limite</th><th class="bp-num">Ação</th></tr></thead>
                <tbody>
                    @forelse($permissions as $perm)
                        <tr>
                            <td><strong>{{ $perm->project_title }}</strong></td>
                            <td>{{ $perm->organization_name }}</td>
                            <td><span class="bp-badge is-{{ $perm->allow_buyer_limit_config ? 'success' : 'warning' }}">{{ $perm->allow_buyer_limit_config ? 'Autorizada' : 'Bloqueada' }}</span></td>
                            <td class="bp-num">
                                <form method="post" action="{{ route('delivery.buyer-limit-requests.permission', [$tenant, $perm->sales_project_id, $perm->organization_id]) }}">
                                    @csrf
                                    <input type="hidden" name="allow_buyer_limit_config" value="{{ $perm->allow_buyer_limit_config ? '0' : '1' }}">
                                    <button type="submit" class="bp-btn" style="min-height:34px;padding:0 11px;font-size:.78rem">{{ $perm->allow_buyer_limit_config ? 'Revogar' : 'Autorizar' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color:var(--bp-muted)">Nenhuma organização compradora vinculada a projetos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection
