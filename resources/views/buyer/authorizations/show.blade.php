@extends('layouts.campo')

@section('title', 'Análise da cobrança')
@section('page-title', 'Análise da cobrança')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'authorizations', $tenantSlug);
    $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $periodFrom = data_get($snapshot, 'identity.period.from');
    $periodTo = data_get($snapshot, 'identity.period.to');
    $periodLabel = ($periodFrom ? \Illuminate\Support\Carbon::parse($periodFrom)->format('d/m/Y') : '—')
        .' a '.($periodTo ? \Illuminate\Support\Carbon::parse($periodTo)->format('d/m/Y') : '—');
    $lines = collect(data_get($snapshot, 'lines', []));
    $hasDates = $lines->contains(fn ($l) => filled(data_get($l, 'delivery_date')));
    $hasCustomers = $lines->contains(fn ($l) => filled(data_get($l, 'customer.name')));
    $hasProjects = $lines->contains(fn ($l) => filled(data_get($l, 'project.name')));
    $statusVal = $round->status->value;
    $statusTone = match ($statusVal) {
        'authorized' => 'success',
        'sent' => 'warning',
        'correction_requested', 'invalidated', 'cancelled' => 'danger',
        default => 'info',
    };
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="bp-alert is-danger">{{ $errors->first() }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div class="min-w-0">
                <a class="bp-btn bp-btn--ghost-hero" style="min-height:30px;padding:0 10px;font-size:.76rem;margin-bottom:.45rem" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug, 'organization' => $organization->id]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Autorizações</a>
                <h1>{{ data_get($snapshot, 'identity.receipt.number') ?: ('Cobrança #'.$round->customer_billing_receipt_id) }}</h1>
                <p>Versão {{ $round->sequence }} · Enviada em {{ $round->sent_at?->format('d/m/Y H:i') ?: '—' }}</p>
            </div>
            <div class="bp-hero-actions">
                <span class="bp-badge is-{{ $statusTone }}" style="font-size:.82rem;padding:.35rem .8rem">{{ $round->status->label() }}</span>
                @if($round->receipt)
                    <a class="bp-btn bp-btn--ghost-hero" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $round->receipt->id]) }}">
                        <i class="ph ph-receipt" aria-hidden="true"></i> Ver faturamento
                    </a>
                @endif
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Projeto</span><strong>{{ data_get($snapshot, 'identity.project.name') ?: '—' }}</strong></div>
            <div class="bp-hero-kpi"><span>Período</span><strong>{{ $periodLabel }}</strong></div>
            <div class="bp-hero-kpi"><span>Valor líquido</span><strong>{{ $money(data_get($snapshot, 'totals.net')) }}</strong></div>
            <div class="bp-hero-kpi"><span>Itens</span><strong>{{ $lines->count() }}</strong></div>
        </div>
    </header>

    @if($isPreviewAdmin && $round->status->value === 'sent')
        <div class="bp-callout is-info">
            <div class="bp-callout-body">
                <i class="ph-fill ph-eye" aria-hidden="true"></i>
                <div>
                    <strong>Modo visualização administrativa</strong>
                    <span>Apenas um representante autorizado da organização compradora pode aprovar ou solicitar correção formalmente.</span>
                </div>
            </div>
        </div>
    @endif

    <section class="bp-panel">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-list-checks" aria-hidden="true"></i> Itens desta versão</h2>
                <p>Bruto: <strong>{{ $money(data_get($snapshot, 'totals.gross')) }}</strong> · Taxas: <strong>{{ $money(data_get($snapshot, 'totals.fees')) }}</strong> · Líquido: <strong>{{ $money(data_get($snapshot, 'totals.net')) }}</strong></p>
            </div>
        </div>

        <div class="bp-dist-cards">
            @foreach($lines as $line)
                <article class="bp-dist-card">
                    <div class="bp-dist-card-top">
                        <div class="bp-dist-product">
                            <x-campo-product-icon :name="data_get($line, 'product.name')" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ data_get($line, 'product.name') }}</strong>
                                @if($hasCustomers && filled(data_get($line, 'customer.name')))
                                    <small>{{ data_get($line, 'customer.name') }}</small>
                                @elseif($hasProjects && filled(data_get($line, 'project.name')))
                                    <small>{{ data_get($line, 'project.name') }}</small>
                                @endif
                            </div>
                        </div>
                        <div class="bp-dist-value">{{ $money(data_get($line, 'net')) }}</div>
                    </div>
                    <div class="bp-dist-meta">
                        @if($hasDates && data_get($line, 'delivery_date'))
                            <span><i class="ph ph-calendar" aria-hidden="true"></i> {{ \Illuminate\Support\Carbon::parse(data_get($line, 'delivery_date'))->format('d/m/Y') }}</span>
                        @endif
                        <span><i class="ph ph-scales" aria-hidden="true"></i> {{ number_format((float) data_get($line, 'quantity'), 3, ',', '.') }} {{ data_get($line, 'product.unit') }}</span>
                        <span><i class="ph ph-tag" aria-hidden="true"></i> {{ $money(data_get($line, 'unit_price')) }}/un</span>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="bp-table-wrap bp-desktop-table">
            <table class="bp-table">
                <thead>
                    <tr>
                        @if($hasDates)<th>Data</th>@endif
                        @if($hasCustomers)<th>Unidade</th>@endif
                        @if($hasProjects)<th>Projeto</th>@endif
                        <th>Produto</th>
                        <th class="bp-num">Quantidade</th>
                        <th class="bp-num">Valor unitário</th>
                        <th class="bp-num">Valor</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($lines as $line)
                    <tr>
                        @if($hasDates)<td>{{ data_get($line, 'delivery_date') ? \Illuminate\Support\Carbon::parse(data_get($line, 'delivery_date'))->format('d/m/Y') : '—' }}</td>@endif
                        @if($hasCustomers)<td>{{ data_get($line, 'customer.name') ?: '—' }}</td>@endif
                        @if($hasProjects)<td>{{ data_get($line, 'project.name') ?: '—' }}</td>@endif
                        <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="data_get($line, 'product.name')" :size="22" /> {{ data_get($line, 'product.name') }}</span></td>
                        <td class="bp-num">{{ number_format((float) data_get($line, 'quantity'), 3, ',', '.') }} {{ data_get($line, 'product.unit') }}</td>
                        <td class="bp-num">{{ $money(data_get($line, 'unit_price')) }}</td>
                        <td class="bp-num"><strong>{{ $money(data_get($line, 'net')) }}</strong></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if(data_get($snapshot, 'fees.calculated', []))
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-percent" aria-hidden="true"></i> Taxas aplicadas</h2></div>
            @foreach(data_get($snapshot, 'fees.calculated', []) as $fee)
                <div class="bp-item">
                    <div>
                        <strong>{{ data_get($fee, 'name') }}</strong>
                        <small>{{ data_get($fee, 'type') === 'percentage' ? number_format((float) data_get($fee, 'rate'), 2, ',', '.').'%' : $money(data_get($fee, 'rate')) }}</small>
                    </div>
                    <strong style="font-variant-numeric:tabular-nums">{{ $money(data_get($fee, 'amount')) }}</strong>
                </div>
            @endforeach
        </section>
    @endif

    @if(data_get($snapshot, 'document.notes'))
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-note" aria-hidden="true"></i> Observações</h2></div>
            <p style="margin:0;font-size:.88rem;line-height:1.45">{{ data_get($snapshot, 'document.notes') }}</p>
        </section>
    @endif

    @if(data_get($snapshot, 'document.attachments', []))
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-paperclip" aria-hidden="true"></i> Anexos congelados desta versão</h2></div>
            <div class="bp-grid-cards">
                @foreach(data_get($snapshot, 'document.attachments', []) as $attachment)
                    <div class="bp-item">
                        <div class="min-w-0">
                            <strong>{{ data_get($attachment, 'name') }}</strong>
                            <small>{{ strtoupper((string) data_get($attachment, 'category', 'ANEXO')) }}</small>
                        </div>
                        <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('buyer.authorizations.attachments.download', ['tenant' => $tenantSlug, 'billingAuthorization' => $round->id, 'document' => data_get($attachment, 'id')]) }}">
                            <i class="ph ph-download-simple" aria-hidden="true"></i> Abrir
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($canRespond)
        <section class="bp-panel">
            <div class="bp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-stamp" aria-hidden="true"></i> Sua decisão</h2>
                    <p>Confirme a autorização do faturamento ou informe exatamente o que precisa ser corrigido.</p>
                </div>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:.65rem">
                <button class="bp-btn bp-btn--primary" type="button" data-buyer-open-modal="buyer-authorize-modal">
                    <i class="ph ph-check-circle" aria-hidden="true"></i> Autorizar faturamento
                </button>
                <button class="bp-btn bp-btn--danger" type="button" data-buyer-open-modal="buyer-correction-modal">
                    <i class="ph ph-warning-circle" aria-hidden="true"></i> Solicitar correção
                </button>
            </div>
        </section>
    @elseif($round->response_message)
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-chat-text" aria-hidden="true"></i> Resposta registrada</h2></div>
            <p style="margin:0;font-size:.88rem;line-height:1.45">{{ $round->response_message }}</p>
        </section>
    @endif
</main>

@if($canRespond)
    <x-campo-modal
        id="buyer-authorize-modal"
        title="Autorizar faturamento?"
        subtitle="Confirme a aprovação dos valores e itens desta versão."
        icon="ph-seal-check"
        variant="sheet"
        size="sm"
    >
        <form id="buyer-authorize-form" method="POST" action="{{ route('buyer.authorizations.authorize', ['tenant' => $tenantSlug, 'billingAuthorization' => $round->id]) }}" style="display:grid;gap:.85rem">
            @csrf
            <div class="bp-grid-2" style="gap:.55rem">
                <div style="padding:.65rem .75rem;border-radius:11px;background:var(--ui-color-surface-soft,#f2f4ef);border:1px solid var(--ui-color-border,#d9e0d7)">
                    <small style="display:block;font-size:.7rem;color:var(--ui-color-text-secondary,#5a6a60)">Valor líquido</small>
                    <strong style="font-size:1rem;font-variant-numeric:tabular-nums">{{ $money(data_get($snapshot, 'totals.net')) }}</strong>
                </div>
                <div style="padding:.65rem .75rem;border-radius:11px;background:var(--ui-color-surface-soft,#f2f4ef);border:1px solid var(--ui-color-border,#d9e0d7)">
                    <small style="display:block;font-size:.7rem;color:var(--ui-color-text-secondary,#5a6a60)">Período</small>
                    <strong style="font-size:.9rem">{{ $periodLabel }}</strong>
                </div>
            </div>
            <label style="display:grid;gap:.3rem;font-size:.8rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Observação (opcional)
                <textarea class="bp-input" name="message" maxlength="1000" style="min-height:76px;width:100%;padding:.55rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit" placeholder="Mensagem opcional para a equipe contábil..."></textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-authorize-form">Confirmar autorização</button>
        </x-slot:footer>
    </x-campo-modal>

    <x-campo-modal
        id="buyer-correction-modal"
        title="Solicitar correção"
        subtitle="Descreva os ajustes necessários para a reemissão desta cobrança."
        icon="ph-warning-circle"
        variant="sheet"
        size="sm"
    >
        <form id="buyer-correction-form" method="POST" action="{{ route('buyer.authorizations.request-correction', ['tenant' => $tenantSlug, 'billingAuthorization' => $round->id]) }}" style="display:grid;gap:.7rem">
            @csrf
            <label for="buyer-correction-reason" style="display:grid;gap:.3rem;font-size:.8rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">O que precisa ser corrigido?
                <textarea id="buyer-correction-reason" name="reason" minlength="5" maxlength="1000" required style="min-height:105px;width:100%;padding:.6rem .75rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit" placeholder="Ex.: quantidade divergente no item tomate em 12/11..."></textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-correction-form">Enviar solicitação</button>
        </x-slot:footer>
    </x-campo-modal>
@endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-buyer-open-modal]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = document.getElementById(button.dataset.buyerOpenModal);
        if (!modal) return;
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(modal);
        } else {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
        }
    });
});
</script>
@endpush
