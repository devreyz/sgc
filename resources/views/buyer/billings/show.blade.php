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
    $statusTone = match ($statusVal) {
        'paid' => 'success',
        'partially_paid', 'draft' => 'warning',
        'cancelled', 'canceled' => 'danger',
        default => 'info',
    };
    $totalGross = (float) $receipt->total_gross;
    $totalNet = (float) $receipt->total_net;
    $totalPaid = (float) $receipt->amount_paid;
    $balance = max(0, $totalNet - $totalPaid);
    $paidPct = $totalNet > 0 ? min(100, (int) round(($totalPaid / $totalNet) * 100)) : 0;

    $periodLabel = ($receipt->from_date && $receipt->to_date)
        ? $receipt->from_date->format('d/m/Y').' a '.$receipt->to_date->format('d/m/Y')
        : null;

    $latestAuthStatus = $latestAuthorization?->status?->value;
    $isDraft = $statusVal === 'draft';
    $isClosed = in_array($statusVal, ['pending_payment', 'partially_paid', 'paid'], true);
    $isInAnalysis = $pendingAuthorization !== null;
    $isAuthorized = $latestAuthStatus === 'authorized';
    $isCorrection = $latestAuthStatus === 'correction_requested';
    $isPaid = $statusVal === 'paid';

    $steps = [
        ['label' => 'Emitido', 'sub' => 'Pela fornecedora', 'state' => $isClosed ? 'done' : 'active', 'icon' => $isClosed ? 'ph-check' : 'ph-note-pencil'],
        ['label' => 'Em conferência', 'sub' => $isCorrection ? 'Correção solicitada' : 'Relação de entregas e notas', 'state' => ($isAuthorized || $isPaid) ? 'done' : ($isCorrection ? 'warning' : ($isInAnalysis ? 'active' : '')), 'icon' => ($isAuthorized || $isPaid) ? 'ph-check' : ($isCorrection ? 'ph-warning' : 'ph-paper-plane-tilt')],
        ['label' => 'Autorizado', 'sub' => 'Aprovação da compradora', 'state' => ($isAuthorized || $isPaid) ? 'done' : '', 'icon' => ($isAuthorized || $isPaid) ? 'ph-check' : 'ph-seal-check'],
        ['label' => 'Liquidado', 'sub' => $isPaid ? 'Pagamento confirmado' : ($paidPct > 0 ? $paidPct.'% pago' : 'Aguardando baixa'), 'state' => $isPaid ? 'done' : ($paidPct > 0 ? 'active' : ''), 'icon' => $isPaid ? 'ph-check' : 'ph-wallet'],
    ];
    $money = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $qtyFmt = fn ($v) => number_format((float) $v, 3, ',', '.');
    $sumDistGross = (float) $distributions->sum(fn ($d) => (float) ($d->gross_value ?: ((float) $d->quantity * (float) $d->unit_price)));
    $unitLinkFlash = session('unit_checkin_url');
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif
    @if($unitLinkFlash)
        <div class="bp-callout is-success">
            <div class="bp-callout-body">
                <i class="ph-fill ph-link" aria-hidden="true"></i>
                <div>
                    <strong>Link da unidade recebedora pronto!</strong>
                    <span>Envie este endereço para o responsável preencher entregas recebidas e solicitar conferências.</span>
                </div>
            </div>
            <div class="bp-copy-row" style="width:100%">
                <code>{{ $unitLinkFlash }}</code>
                <button type="button" class="bp-btn bp-btn--primary" style="min-height:34px;padding:0 12px;font-size:.78rem" data-copy-link="{{ $unitLinkFlash }}">
                    <i class="ph ph-copy" aria-hidden="true"></i> Copiar link
                </button>
            </div>
        </div>
    @endif
    @if($errors->any())<div class="bp-alert is-danger">{{ $errors->first() }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div class="min-w-0">
                <a class="bp-btn bp-btn--ghost-hero bp-hero-back" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Faturamentos</a>
                <h1>{{ $receipt->formatted_number ?? ('Fatura #'.$receipt->id) }}</h1>
                <p>
                    {{ $receipt->project?->title }}
                    · Emissão: {{ $receipt->issued_at?->format('d/m/Y') ?: '—' }}
                    @if($periodLabel) · Período: {{ $periodLabel }}@endif
                    · {{ $receipt->customer?->trade_name ?: ($receipt->customer?->name ?: 'Consolidado') }}
                </p>
            </div>
            <div class="bp-hero-actions">
                <span class="bp-badge is-{{ $statusTone }} bp-badge--lg">{{ $statusLabel }}</span>
                @if($pendingAuthorization)
                    <a class="bp-btn bp-btn--accent" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $pendingAuthorization->id]) }}">
                        <i class="ph ph-seal-check" aria-hidden="true"></i> Revisar e responder
                    </a>
                @endif
                @if($verificationUrl)
                    <a class="bp-btn bp-btn--ghost-hero" href="{{ $verificationUrl }}">
                        <i class="ph ph-file-pdf" aria-hidden="true"></i> Comprovante / PDF
                    </a>
                @endif
            </div>
        </div>

        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Total bruto</span><strong>{{ $money($totalGross) }}</strong></div>
            <div class="bp-hero-kpi"><span>Total líquido</span><strong>{{ $money($totalNet) }}</strong></div>
            <div class="bp-hero-kpi"><span>Pago</span><strong>{{ $money($totalPaid) }}</strong></div>
            <div class="bp-hero-kpi"><span>Saldo</span><strong>{{ $money($balance) }}</strong></div>
        </div>

        @if($totalNet > 0)
            <div class="bp-progress">
                <div class="bp-progress-meta"><span>Progresso de liquidação</span><strong>{{ $paidPct }}% pago</strong></div>
                <div class="bp-progress-track"><span class="bp-progress-fill" style="width:{{ $paidPct }}%"></span></div>
            </div>
        @endif
    </header>

    {{-- FLUXO DO FATURAMENTO --}}
    <section class="bp-panel">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-flow-arrow" aria-hidden="true"></i> Fluxo de revisão e faturamento</h2>
                <p>Acompanhe em que etapa esta cobrança se encontra.</p>
            </div>
        </div>

        <div class="bp-stepper" role="list" aria-label="Etapas do faturamento">
            @foreach($steps as $step)
                <div class="bp-step {{ $step['state'] ? 'is-'.$step['state'] : '' }}" role="listitem">
                    <div class="bp-step-head">
                        <span class="bp-step-dot" aria-hidden="true"><i class="ph {{ $step['icon'] }}"></i></span>
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $step['label'] }}</span>
                    </div>
                    <span class="bp-step-sub">{{ $step['sub'] }}</span>
                </div>
            @endforeach
        </div>

        @if($pendingAuthorization)
            <div class="bp-callout is-warning">
                <div class="bp-callout-body">
                    <i class="ph-fill ph-seal-warning" aria-hidden="true"></i>
                    <div>
                        <strong>Aguardando análise da organização (versão {{ $pendingAuthorization->sequence }})</strong>
                        <span>Confira os itens, somatórias e notas fiscais abaixo e registre a autorização ou solicite correção formalmente.</span>
                    </div>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
                    @if($canRespondAuthorization)
                        <button type="button" class="bp-btn bp-btn--primary" data-buyer-open-modal="buyer-billing-authorize-modal">
                            <i class="ph ph-check-circle" aria-hidden="true"></i> Autorizar faturamento
                        </button>
                        <button type="button" class="bp-btn bp-btn--danger" data-buyer-open-modal="buyer-billing-correction-modal">
                            <i class="ph ph-warning-circle" aria-hidden="true"></i> Solicitar correção
                        </button>
                    @endif
                    <a class="bp-btn" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $pendingAuthorization->id]) }}">
                        <i class="ph ph-eye" aria-hidden="true"></i> Ver versão congelada
                    </a>
                </div>
            </div>
        @elseif($isDraft)
            <div class="bp-callout is-info">
                <div class="bp-callout-body">
                    <i class="ph-fill ph-info" aria-hidden="true"></i>
                    <div>
                        <strong>Cobrança aguardando emissão final pela fornecedora</strong>
                        <span>Assim que a organização fornecedora concluir o envio dos valores e notas fiscais, o faturamento ficará disponível para autorização formal.</span>
                    </div>
                </div>
            </div>
        @elseif($isCorrection)
            <div class="bp-callout is-warning">
                <div class="bp-callout-body">
                    <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
                    <div>
                        <strong>Correção solicitada na versão {{ $latestAuthorization->sequence }}</strong>
                        <span>{{ $latestAuthorization->response_message ?: 'A organização pediu ajustes antes de autorizar.' }}</span>
                    </div>
                </div>
            </div>
        @elseif($isAuthorized)
            <div class="bp-callout is-success">
                <div class="bp-callout-body">
                    <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
                    <div>
                        <strong>Faturamento autorizado pela organização</strong>
                        <span>Autorizado em {{ $latestAuthorization->responded_at?->format('d/m/Y H:i') ?: '—' }} (versão {{ $latestAuthorization->sequence }}).</span>
                    </div>
                </div>
            </div>
        @endif
    </section>

    {{-- ITENS E SOMATÓRIAS DO FATURAMENTO (Geral, Por Unidade e Entregas Individuais) --}}
    <section class="bp-panel" id="itens-faturamento">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-sigma" aria-hidden="true"></i> Somatória de produtos e entregas</h2>
                <p>Alterne facilmente entre o total por produto, o total de cada unidade recebedora e cada entrega individual.</p>
            </div>
        </div>

        <div class="bp-summary-strip">
            <div class="bp-summary-tile">
                <span>Produtos distintos</span>
                <strong>{{ $consolidatedLines->count() }}</strong>
            </div>
            <div class="bp-summary-tile">
                <span>Unidades recebedoras</span>
                <strong>{{ $byCustomer->count() }}</strong>
            </div>
            <div class="bp-summary-tile">
                <span>Entregas individuais</span>
                <strong>{{ $distributions->count() }}</strong>
            </div>
            @foreach($totalsByUnit as $u)
                <div class="bp-summary-tile">
                    <span>Total entregue ({{ strtoupper($u['unit']) }})</span>
                    <strong>{{ $qtyFmt($u['quantity']) }} {{ $u['unit'] }}</strong>
                </div>
            @endforeach
        </div>

        <div class="bp-tabs" role="tablist" aria-label="Visão dos itens do faturamento">
            <button type="button" class="bp-tab is-active" role="tab" aria-selected="true" data-bp-tab="summary">
                <i class="ph ph-sigma" aria-hidden="true"></i> Somatória por produto <span class="bp-tab-count">{{ $consolidatedLines->count() }}</span>
            </button>
            <button type="button" class="bp-tab" role="tab" aria-selected="false" data-bp-tab="units">
                <i class="ph ph-buildings" aria-hidden="true"></i> Por unidade <span class="bp-tab-count">{{ $byCustomer->count() }}</span>
            </button>
            <button type="button" class="bp-tab" role="tab" aria-selected="false" data-bp-tab="individual">
                <i class="ph ph-list-bullets" aria-hidden="true"></i> Entregas individuais <span class="bp-tab-count">{{ $distributions->count() }}</span>
            </button>
        </div>

        {{-- TAB 1: SOMATÓRIA POR PRODUTO --}}
        <div class="bp-tab-panel" data-bp-panel="summary">
            @if($consolidatedLines->isNotEmpty())
                <div class="bp-dist-cards">
                    @foreach($consolidatedLines as $line)
                        <article class="bp-dist-card">
                            <div class="bp-dist-card-top">
                                <div class="bp-dist-product">
                                    <x-campo-product-icon :name="$line['product']" :size="28" />
                                    <div class="min-w-0">
                                        <strong>{{ $line['product'] }}</strong>
                                        <small>{{ $qtyFmt($line['quantity']) }} {{ $line['unit'] }} × {{ $money($line['unit_price']) }}</small>
                                    </div>
                                </div>
                                <div class="bp-dist-value">{{ $money($line['document_amount']) }}</div>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="bp-table-wrap bp-desktop-table">
                    <table class="bp-table">
                        <thead>
                            <tr><th>Produto</th><th class="bp-num">Quantidade total</th><th class="bp-num">Unitário</th><th class="bp-num">Bruto</th><th class="bp-num">Líquido</th></tr>
                        </thead>
                        <tbody>
                            @foreach($consolidatedLines as $line)
                                <tr>
                                    <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="$line['product']" :size="22" /> {{ $line['product'] }}</span></td>
                                    <td class="bp-num"><strong>{{ $qtyFmt($line['quantity']) }} {{ $line['unit'] }}</strong></td>
                                    <td class="bp-num">{{ $money($line['unit_price']) }}</td>
                                    <td class="bp-num">{{ $money($line['document_gross']) }}</td>
                                    <td class="bp-num"><strong>{{ $money($line['document_amount']) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3" class="bp-num">Total consolidado</th>
                                <th class="bp-num">{{ $money($consolidatedLines->sum('document_gross')) }}</th>
                                <th class="bp-num">{{ $money($consolidatedLines->sum('document_amount')) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @else
                <p style="margin:0;color:var(--bp-muted);font-size:.86rem">Nenhum produto consolidado disponível.</p>
            @endif
        </div>

        {{-- TAB 2: SOMATÓRIA POR UNIDADE RECEBEDORA --}}
        <div class="bp-tab-panel" data-bp-panel="units" hidden>
            @if($byCustomer->isNotEmpty())
                <div class="bp-unit-list">
                    @foreach($byCustomer as $uIdx => $unit)
                        <details class="bp-unit-card" @if($uIdx === 0 || $byCustomer->count() <= 2) open @endif>
                            <summary>
                                <div class="min-w-0">
                                    <strong style="display:block;font-size:.92rem">{{ $unit['customer_name'] }}</strong>
                                    <small style="color:var(--bp-muted);font-size:.76rem">{{ $unit['products_count'] }} produto(s) · {{ $unit['deliveries_count'] }} entrega(s)</small>
                                </div>
                                <strong style="font-size:1rem;font-variant-numeric:tabular-nums;color:var(--bp-primary)">{{ $money($unit['total_gross']) }}</strong>
                            </summary>
                            <div class="bp-unit-body">
                                <div class="bp-dist-cards" style="display:grid">
                                    @foreach($unit['products'] as $up)
                                        <div class="bp-dist-card" style="background:var(--bp-card)">
                                            <div class="bp-dist-card-top">
                                                <div class="bp-dist-product">
                                                    <x-campo-product-icon :name="$up['product']" :size="24" />
                                                    <div class="min-w-0">
                                                        <strong>{{ $up['product'] }}</strong>
                                                        <small>{{ $qtyFmt($up['quantity']) }} {{ $up['unit'] }} × {{ $money($up['unit_price']) }} · {{ $up['count'] }} entrega(s)</small>
                                                    </div>
                                                </div>
                                                <div class="bp-dist-value">{{ $money($up['gross']) }}</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    @endforeach
                </div>
            @else
                <p style="margin:0;color:var(--bp-muted);font-size:.86rem">Nenhuma unidade recebedora vinculada às entregas.</p>
            @endif
        </div>

        {{-- TAB 3: ENTREGAS INDIVIDUAIS (com filtro por unidade e busca) --}}
        <div class="bp-tab-panel" data-bp-panel="individual" hidden style="display:grid;gap:.75rem">
            @if($distributions->isNotEmpty())
                <div style="display:flex;flex-wrap:wrap;gap:.55rem;align-items:end">
                    <label class="grid gap-1 text-xs font-bold flex-1 min-w-[170px]" style="color:var(--bp-muted)">Unidade recebedora
                        <select class="bp-input" id="bp-ind-customer-filter" style="min-height:38px">
                            <option value="">Todas as unidades</option>
                            @foreach($byCustomer as $u)
                                <option value="{{ $u['customer_id'] }}">{{ $u['customer_name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold flex-1 min-w-[170px]" style="color:var(--bp-muted)">Buscar produto
                        <input class="bp-input" type="search" id="bp-ind-product-filter" placeholder="Nome do produto..." style="min-height:38px">
                    </label>
                    <div class="bp-badge is-info" id="bp-ind-summary-badge" style="min-height:38px;padding:0 12px;font-size:.8rem">
                        {{ $distributions->count() }} entrega(s) · {{ $money($sumDistGross) }}
                    </div>
                </div>

                <div class="bp-dist-cards" id="bp-ind-cards">
                    @foreach($distributions as $dist)
                        @php
                            $distGross = (float) ($dist->gross_value ?: ((float) $dist->quantity * (float) $dist->unit_price));
                            $cName = $dist->customer?->trade_name ?: ($dist->customer?->name ?: 'Unidade não informada');
                            $pName = $dist->product?->name ?: 'Produto não identificado';
                        @endphp
                        <article class="bp-dist-card" data-ind-row data-customer-id="{{ (int) $dist->customer_id }}" data-product="{{ mb_strtolower($pName) }}" data-gross="{{ $distGross }}">
                            <div class="bp-dist-card-top">
                                <div class="bp-dist-product">
                                    <x-campo-product-icon :name="$pName" :size="28" />
                                    <div class="min-w-0">
                                        <strong>{{ $pName }}</strong>
                                        <small>{{ $cName }}</small>
                                    </div>
                                </div>
                                <div class="bp-dist-value">{{ $money($distGross) }}</div>
                            </div>
                            <div class="bp-dist-meta">
                                <span><i class="ph ph-calendar" aria-hidden="true"></i> {{ $dist->delivery_date?->format('d/m/Y') ?: '—' }}</span>
                                <span><i class="ph ph-scales" aria-hidden="true"></i> {{ $qtyFmt($dist->quantity) }} {{ $dist->product?->unit ?: 'un' }}</span>
                                <span><i class="ph ph-tag" aria-hidden="true"></i> {{ $money($dist->unit_price) }}/un</span>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="bp-table-wrap bp-desktop-table">
                    <table class="bp-table">
                        <thead><tr><th>Data</th><th>Unidade</th><th>Produto</th><th class="bp-num">Qtd.</th><th class="bp-num">Unitário</th><th class="bp-num">Bruto</th></tr></thead>
                        <tbody>
                        @foreach($distributions as $dist)
                            @php
                                $distGross = (float) ($dist->gross_value ?: ((float) $dist->quantity * (float) $dist->unit_price));
                                $pName = $dist->product?->name ?: 'Produto não identificado';
                            @endphp
                            <tr data-ind-row data-customer-id="{{ (int) $dist->customer_id }}" data-product="{{ mb_strtolower($pName) }}" data-gross="{{ $distGross }}">
                                <td>{{ $dist->delivery_date?->format('d/m/Y') ?: '—' }}</td>
                                <td>{{ $dist->customer?->trade_name ?: ($dist->customer?->name ?: '—') }}</td>
                                <td><span style="display:inline-flex;align-items:center;gap:.4rem"><x-campo-product-icon :name="$pName" :size="22" /> {{ $pName }}</span></td>
                                <td class="bp-num">{{ $qtyFmt($dist->quantity) }} {{ $dist->product?->unit }}</td>
                                <td class="bp-num">{{ $money($dist->unit_price) }}</td>
                                <td class="bp-num"><strong>{{ $money($distGross) }}</strong></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="5" class="bp-num">Total bruto das entregas</th>
                                <th class="bp-num">{{ $money($sumDistGross) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @else
                <p style="margin:0;color:var(--bp-muted);font-size:.86rem">Nenhuma entrega individual vinculada a este faturamento.</p>
            @endif
        </div>
    </section>

    {{-- CONFERÊNCIA DA UNIDADE RECEBEDORA E CORREÇÕES --}}
    <section class="bp-panel" id="conferencia">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-clipboard-text" aria-hidden="true"></i> Conferência da unidade recebedora</h2>
                <p>Permita que a escola/unidade preencha o que foi realmente entregue, solicite conferência ou aponte correções.</p>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:.45rem">
                @if($canSubmitConference)
                    <button type="button" class="bp-btn bp-btn--primary" data-buyer-open-modal="buyer-conference-modal">
                        <i class="ph ph-check-square-offset" aria-hidden="true"></i> Preencher entregue / conferir
                    </button>
                @endif
                @if($canManageUnits)
                    <button type="button" class="bp-btn" data-buyer-open-modal="buyer-unit-auth-modal">
                        <i class="ph ph-user-plus" aria-hidden="true"></i> Autorizar unidade
                    </button>
                @endif
            </div>
        </div>

        @if($unitAuthorizations->isNotEmpty())
            <div style="display:grid;gap:.45rem">
                <strong style="font-size:.82rem;color:var(--bp-muted)">Unidades autorizadas com link ativo ({{ $unitAuthorizations->count() }})</strong>
                @foreach($unitAuthorizations as $ua)
                    @php
                        $uaUrl = route('buyer.unit-checkin.show', ['tenant' => $tenantSlug, 'token' => $ua->token]);
                    @endphp
                    <div class="bp-item" style="flex-direction:column;align-items:stretch;gap:.45rem">
                        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;align-items:center">
                            <div class="min-w-0">
                                <strong>{{ $ua->customer?->trade_name ?: $ua->customer?->name }} — {{ $ua->authorized_name }}</strong>
                                <small>
                                    @if($ua->can_record_deliveries)Preencher entregas @endif
                                    @if($ua->can_record_deliveries && $ua->can_request_conference)· @endif
                                    @if($ua->can_request_conference)Solicitar conferência/correção @endif
                                </small>
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                                <button type="button" class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.76rem" data-copy-link="{{ $uaUrl }}">
                                    <i class="ph ph-copy" aria-hidden="true"></i> Copiar link
                                </button>
                                @if($canManageUnits)
                                    <form method="POST" action="{{ route('buyer.unit-authorizations.revoke', ['tenant' => $tenantSlug, 'unitAuthorization' => $ua->id]) }}">
                                        @csrf
                                        <button type="submit" class="bp-btn bp-btn--danger" style="min-height:34px;padding:0 10px;font-size:.76rem">Revogar</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if($deliveryConferences->isNotEmpty())
            <div style="display:grid;gap:.65rem;padding-top:.4rem;border-top:1px solid var(--bp-line)">
                <strong style="font-size:.82rem;color:var(--bp-muted)">Registros e solicitações enviadas ({{ $deliveryConferences->count() }})</strong>
                @foreach($deliveryConferences as $conf)
                    <article class="bp-item" style="flex-direction:column;align-items:stretch;gap:.55rem">
                        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;align-items:flex-start">
                            <div>
                                <strong>{{ $conf->kindLabel() }} · {{ $conf->customer?->trade_name ?: $conf->customer?->name }}</strong>
                                <small>Por {{ $conf->submitted_by_name }} · {{ $conf->created_at?->format('d/m/Y H:i') }}@if($conf->delivery_date) · Entrega: {{ $conf->delivery_date->format('d/m/Y') }}@endif</small>
                            </div>
                            <span class="bp-badge is-{{ $conf->statusTone() }}">{{ $conf->statusLabel() }}</span>
                        </div>
                        @if(!empty($conf->items))
                            <div class="bp-table-wrap">
                                <table class="bp-table" style="min-width:420px">
                                    <thead><tr><th>Produto</th><th class="bp-num">Previsto</th><th class="bp-num">Recebido</th><th class="bp-num">Dif.</th></tr></thead>
                                    <tbody>
                                        @foreach($conf->items as $ci)
                                            @php $diff = (float) ($ci['difference'] ?? 0); @endphp
                                            <tr>
                                                <td>{{ $ci['product_name'] ?? 'Produto' }}</td>
                                                <td class="bp-num">{{ $qtyFmt($ci['expected_quantity'] ?? 0) }} {{ $ci['unit'] ?? '' }}</td>
                                                <td class="bp-num"><strong>{{ $qtyFmt($ci['received_quantity'] ?? 0) }} {{ $ci['unit'] ?? '' }}</strong></td>
                                                <td class="bp-num {{ $diff > 0 ? 'bp-diff-pos' : ($diff < 0 ? 'bp-diff-neg' : 'bp-diff-zero') }}">{{ $diff > 0 ? '+' : '' }}{{ $qtyFmt($diff) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                        @if($conf->notes)<small style="margin:0;color:var(--bp-text)"><strong>Obs.:</strong> {{ $conf->notes }}</small>@endif
                        @if($conf->review_notes)<small style="margin:0;color:var(--bp-primary)"><strong>Retorno ({{ $conf->reviewer?->name ?: 'Equipe' }}):</strong> {{ $conf->review_notes }}</small>@endif
                    </article>
                @endforeach
            </div>
        @else
            <p style="margin:0;color:var(--bp-muted);font-size:.84rem">Nenhum preenchimento de entrega ou solicitação de conferência registrado para este faturamento ainda.</p>
        @endif
    </section>

    {{-- TAXAS / ENCARGOS (CONDICIONAL) --}}
    @if($fees->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-percent" aria-hidden="true"></i> Taxas e encargos aplicados</h2></div>
            @foreach($fees as $fee)
                <div class="bp-item">
                    <div class="min-w-0">
                        <strong>{{ $fee['name'] ?? 'Taxa' }}</strong>
                        <small>
                            {{ ($fee['nature'] ?? 'discount') === 'accrual' ? 'Acréscimo' : 'Desconto' }}
                            · {{ ($fee['type'] ?? 'percentage') === 'percentage' ? number_format((float) ($fee['rate'] ?? 0), 2, ',', '.').'%' : $money($fee['rate'] ?? 0) }}
                        </small>
                    </div>
                    <strong style="font-variant-numeric:tabular-nums">{{ $money($fee['amount'] ?? 0) }}</strong>
                </div>
            @endforeach
        </section>
    @endif

    {{-- NOTAS FISCAIS E DOCUMENTOS RECEBIDOS DA FORNECEDORA --}}
    <section class="bp-panel" id="documentos">
        <div class="bp-panel-head">
            <div>
                <h2><i class="ph-fill ph-paperclip" aria-hidden="true"></i> Notas fiscais e documentos recebidos ({{ $documents->count() }})</h2>
                <p>Notas fiscais, relação de entregas e anexos disponibilizados pela organização fornecedora através do Portal Contábil.</p>
            </div>
        </div>

        @if($documents->isNotEmpty())
            <div class="bp-grid-cards">
                @foreach($documents as $doc)
                    @php
                        $ext = strtoupper((string) ($doc->extension ?: pathinfo((string) $doc->path, PATHINFO_EXTENSION) ?: 'ARQ'));
                        $isPreviewable = str_contains((string) $doc->mime_type, 'pdf') || str_starts_with((string) $doc->mime_type, 'image/');
                        $cleanNotes = trim((string) preg_replace('/\s*sha256:[a-f0-9]+/i', '', (string) $doc->notes));
                    @endphp
                    <div class="bp-item" style="flex-direction:column;align-items:stretch;gap:.55rem">
                        <div style="display:flex;justify-content:space-between;gap:.6rem;align-items:flex-start">
                            <div class="min-w-0">
                                <strong>{{ $doc->name ?: ($doc->original_name ?: 'Documento #'.$doc->id) }}</strong>
                                <small>{{ $ext }} · {{ $doc->formatted_size }} · {{ ($doc->document_date ?? $doc->created_at)?->format('d/m/Y') }}</small>
                            </div>
                            <span class="bp-badge is-info">{{ $doc->category?->label() ?? 'Documento' }}</span>
                        </div>
                        @if($cleanNotes !== '')
                            <small style="margin:0;color:var(--bp-muted)">{{ $cleanNotes }}</small>
                        @endif
                        <div style="display:flex;flex-wrap:wrap;gap:.45rem;padding-top:.4rem;border-top:1px solid var(--bp-line)">
                            @if(str_contains((string) $doc->mime_type, 'pdf'))
                                <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" data-sgc-pdf title="{{ $doc->name ?: $doc->original_name }}" href="{{ route('buyer.billings.document', ['tenant' => $tenantSlug, 'receipt' => $receipt->id, 'document' => $doc->id, 'preview' => 1]) }}">
                                    <i class="ph ph-eye" aria-hidden="true"></i> Visualizar
                                </a>
                            @elseif(str_starts_with((string) $doc->mime_type, 'image/'))
                                <button
                                    type="button"
                                    class="bp-btn"
                                    style="min-height:34px;padding:0 10px;font-size:.78rem"
                                    data-buyer-preview-image="{{ route('buyer.billings.document', ['tenant' => $tenantSlug, 'receipt' => $receipt->id, 'document' => $doc->id, 'preview' => 1]) }}"
                                    data-buyer-preview-download="{{ route('buyer.billings.document', ['tenant' => $tenantSlug, 'receipt' => $receipt->id, 'document' => $doc->id]) }}"
                                    data-buyer-preview-title="{{ $doc->name ?: ($doc->original_name ?: 'Documento #'.$doc->id) }}"
                                >
                                    <i class="ph ph-eye" aria-hidden="true"></i> Visualizar
                                </button>
                            @endif
                            <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('buyer.billings.document', ['tenant' => $tenantSlug, 'receipt' => $receipt->id, 'document' => $doc->id]) }}">
                                <i class="ph ph-download-simple" aria-hidden="true"></i> Baixar
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p style="margin:0;color:var(--bp-muted);font-size:.86rem">Nenhuma nota fiscal ou documento foi disponibilizado pela organização fornecedora para este faturamento ainda.</p>
        @endif
    </section>

    {{-- AUTORIZAÇÕES VINCULADAS --}}
    @if($authorizations->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-seal-check" aria-hidden="true"></i> Histórico de autorizações</h2></div>
            @foreach($authorizations as $auth)
                @php
                    $aVal = $auth->status->value;
                    $aTone = match ($aVal) {
                        'authorized' => 'success',
                        'sent' => 'warning',
                        'correction_requested', 'invalidated', 'cancelled' => 'danger',
                        default => 'info',
                    };
                @endphp
                <a class="bp-item" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $auth->id]) }}">
                    <div class="min-w-0">
                        <strong>Versão {{ $auth->sequence }}</strong>
                        <small>Enviada em {{ $auth->sent_at?->format('d/m/Y H:i') ?: '—' }}@if($auth->responded_at) · Respondida em {{ $auth->responded_at->format('d/m/Y H:i') }}@endif</small>
                    </div>
                    <span class="bp-badge is-{{ $aTone }}">{{ $auth->status->label() }}</span>
                </a>
            @endforeach
        </section>
    @endif

    {{-- PAGAMENTOS REGISTRADOS --}}
    @if($receipt->payments->isNotEmpty())
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-wallet" aria-hidden="true"></i> Pagamentos registrados</h2></div>
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead><tr><th>Data</th><th>Forma</th><th class="bp-num">Valor</th></tr></thead>
                    <tbody>
                    @foreach($receipt->payments as $pay)
                        <tr>
                            <td>{{ $pay->payment_date?->format('d/m/Y') ?: '—' }}</td>
                            <td>{{ $pay->payment_method ?: '—' }}</td>
                            <td class="bp-num"><strong>{{ $money($pay->amount) }}</strong></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</main>

@if($canRespondAuthorization && $pendingAuthorization)
    <x-campo-modal
        id="buyer-billing-authorize-modal"
        title="Autorizar faturamento?"
        subtitle="Confirme a aprovação dos valores, entregas e notas fiscais desta versão."
        icon="ph-seal-check"
        variant="sheet"
        size="sm"
    >
        <form id="buyer-billing-authorize-form" method="POST" action="{{ route('buyer.authorizations.authorize', ['tenant' => $tenantSlug, 'billingAuthorization' => $pendingAuthorization->id]) }}" style="display:grid;gap:.85rem">
            @csrf
            <div class="bp-grid-2" style="gap:.55rem">
                <div style="padding:.65rem .75rem;border-radius:11px;background:var(--ui-color-surface-soft,#f2f4ef);border:1px solid var(--ui-color-border,#d9e0d7)">
                    <small style="display:block;font-size:.7rem;color:var(--ui-color-text-secondary,#5a6a60)">Valor líquido</small>
                    <strong style="font-size:1rem;font-variant-numeric:tabular-nums">{{ $money($totalNet) }}</strong>
                </div>
                <div style="padding:.65rem .75rem;border-radius:11px;background:var(--ui-color-surface-soft,#f2f4ef);border:1px solid var(--ui-color-border,#d9e0d7)">
                    <small style="display:block;font-size:.7rem;color:var(--ui-color-text-secondary,#5a6a60)">Versão</small>
                    <strong style="font-size:.9rem">Versão {{ $pendingAuthorization->sequence }}</strong>
                </div>
            </div>
            <label style="display:grid;gap:.3rem;font-size:.8rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Observação (opcional)
                <textarea class="bp-input" name="message" maxlength="1000" style="min-height:76px;width:100%;padding:.55rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit" placeholder="Mensagem opcional para a equipe contábil..."></textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-billing-authorize-form">Confirmar autorização</button>
        </x-slot:footer>
    </x-campo-modal>

    <x-campo-modal
        id="buyer-billing-correction-modal"
        title="Solicitar correção"
        subtitle="Descreva os ajustes necessários para a reemissão desta cobrança."
        icon="ph-warning-circle"
        variant="sheet"
        size="sm"
    >
        <form id="buyer-billing-correction-form" method="POST" action="{{ route('buyer.authorizations.request-correction', ['tenant' => $tenantSlug, 'billingAuthorization' => $pendingAuthorization->id]) }}" style="display:grid;gap:.7rem">
            @csrf
            <label for="buyer-billing-correction-reason" style="display:grid;gap:.3rem;font-size:.8rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">O que precisa ser corrigido?
                <textarea id="buyer-billing-correction-reason" name="reason" minlength="5" maxlength="1000" required style="min-height:105px;width:100%;padding:.6rem .75rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:11px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit" placeholder="Ex.: quantidade divergente no item tomate em 12/11..."></textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-billing-correction-form">Enviar solicitação</button>
        </x-slot:footer>
    </x-campo-modal>
@endif

<x-campo-modal
    id="buyer-doc-preview-modal"
    title="Visualizar documento"
    subtitle="Documento disponibilizado pela organização fornecedora."
    icon="ph-eye"
    variant="sheet"
    size="lg"
>
    <div style="display:grid;place-items:center;min-height:220px;max-height:70dvh;overflow:auto;background:var(--ui-color-surface-soft,#f2f4ef);border-radius:12px;padding:.5rem">
        <img id="buyer-doc-preview-img" alt="Prévia do documento" style="max-width:100%;height:auto;border-radius:8px;display:block">
    </div>
    <x-slot:footer>
        <button class="campo-modal-btn" type="button" data-campo-modal-close>Fechar</button>
        <a class="campo-modal-btn is-primary" id="buyer-doc-preview-download" href="#">Baixar arquivo</a>
    </x-slot:footer>
</x-campo-modal>

@if($canSubmitConference)
    <x-campo-modal
        id="buyer-conference-modal"
        title="Preencher entregue / conferir"
        subtitle="Informe o que foi recebido pela unidade ou solicite conferência/correção."
        icon="ph-check-square-offset"
        variant="sheet"
        size="lg"
    >
        <form id="buyer-conference-form" method="POST" action="{{ route('buyer.conferences.store', ['tenant' => $tenantSlug]) }}" style="display:grid;gap:.8rem">
            @csrf
            <input type="hidden" name="customer_billing_receipt_id" value="{{ $receipt->id }}">
            <input type="hidden" name="sales_project_id" value="{{ $receipt->sales_project_id }}">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:.6rem">
                <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Unidade recebedora
                    <select name="customer_id" required style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                        @foreach($orgCustomers as $oc)
                            <option value="{{ $oc->id }}" @selected((int) $receipt->customer_id === (int) $oc->id)>{{ $oc->trade_name ?: $oc->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Tipo de registro
                    <select name="kind" required style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                        <option value="delivery_report">Informar o que foi entregue</option>
                        <option value="conference_request">Solicitar conferência</option>
                        <option value="correction_request">Solicitar correção</option>
                    </select>
                </label>
                <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Data da entrega
                    <input type="date" name="delivery_date" value="{{ now()->toDateString() }}" style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                </label>
            </div>

            @if($consolidatedLines->isNotEmpty())
                <div style="display:grid;gap:.45rem;max-height:290px;overflow-y:auto;padding-right:2px">
                    @foreach($consolidatedLines as $idx => $line)
                        <div style="display:grid;grid-template-columns:1fr 120px;gap:.55rem;align-items:center;padding:.55rem .7rem;border:1px solid var(--ui-color-border,#d9e0d7);border-radius:10px;background:var(--ui-color-surface-soft,#f2f4ef)">
                            <div style="min-width:0">
                                <strong style="display:block;font-size:.84rem">{{ $line['product'] }}</strong>
                                <small style="color:var(--ui-color-text-secondary,#5a6a60);font-size:.74rem">Previsto: {{ $qtyFmt($line['quantity']) }} {{ $line['unit'] }}</small>
                                <input type="hidden" name="items[{{ $idx }}][product_name]" value="{{ $line['product'] }}">
                                <input type="hidden" name="items[{{ $idx }}][unit]" value="{{ $line['unit'] }}">
                                <input type="hidden" name="items[{{ $idx }}][expected_quantity]" value="{{ $line['quantity'] }}">
                            </div>
                            <input type="number" step="0.001" min="0" inputmode="decimal" name="items[{{ $idx }}][received_quantity]" placeholder="Recebido" style="min-height:36px;padding:.35rem .55rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:9px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);text-align:right;font:inherit;font-size:.85rem">
                        </div>
                    @endforeach
                </div>
            @endif

            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Observações / divergências
                <textarea name="notes" maxlength="2000" style="min-height:76px;padding:.55rem .7rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit" placeholder="Descreva diferenças, faltas, avarias ou o pedido de conferência..."></textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="campo-modal-btn" type="button" data-campo-modal-close>Cancelar</button>
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-conference-form">Enviar registro</button>
        </x-slot:footer>
    </x-campo-modal>
@endif

@if($canManageUnits)
    <x-campo-modal
        id="buyer-unit-auth-modal"
        title="Autorizar unidade recebedora"
        subtitle="Gere um link exclusivo para a escola/unidade preencher entregas recebidas e pedir conferências."
        icon="ph-user-plus"
        variant="sheet"
        size="sm"
    >
        <form id="buyer-unit-auth-form" method="POST" action="{{ route('buyer.unit-authorizations.store', ['tenant' => $tenantSlug]) }}" style="display:grid;gap:.75rem">
            @csrf
            <input type="hidden" name="sales_project_id" value="{{ $receipt->sales_project_id }}">
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Unidade recebedora
                <select name="customer_id" required style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
                    @foreach($orgCustomers as $oc)
                        <option value="{{ $oc->id }}" @selected((int) $receipt->customer_id === (int) $oc->id)>{{ $oc->trade_name ?: $oc->name }}</option>
                    @endforeach
                </select>
            </label>
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">Nome do responsável na unidade
                <input type="text" name="authorized_name" required maxlength="160" placeholder="Ex.: Maria (Diretora / Merendeira)" style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
            </label>
            <label style="display:grid;gap:.25rem;font-size:.78rem;font-weight:700;color:var(--ui-color-text-secondary,#5a6a60)">E-mail (opcional)
                <input type="email" name="authorized_email" maxlength="190" placeholder="responsavel@escola.gov.br" style="min-height:40px;padding:.45rem .65rem;border:1px solid var(--ui-color-border-strong,#bbc9bd);border-radius:10px;background:var(--ui-color-surface,#fffefb);color:var(--ui-color-text,#1d2922);font:inherit">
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
            <button class="campo-modal-btn is-primary" type="submit" form="buyer-unit-auth-form">Gerar link autorizado</button>
        </x-slot:footer>
    </x-campo-modal>
@endif
@endsection

@push('scripts')
<script>
(() => {
    // Abas de visualização dos itens
    const tabs = [...document.querySelectorAll('[data-bp-tab]')];
    const panels = [...document.querySelectorAll('[data-bp-panel]')];
    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.dataset.bpTab;
            tabs.forEach((t) => {
                const active = t === tab;
                t.classList.toggle('is-active', active);
                t.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach((p) => { p.hidden = p.dataset.bpPanel !== target; });
        });
    });

    // Filtro ao vivo das entregas individuais
    const customerFilter = document.getElementById('bp-ind-customer-filter');
    const productFilter = document.getElementById('bp-ind-product-filter');
    const summaryBadge = document.getElementById('bp-ind-summary-badge');
    const rows = [...document.querySelectorAll('[data-ind-row]')];
    const money = (v) => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    function filterIndividual() {
        const cid = customerFilter?.value || '';
        const q = (productFilter?.value || '').trim().toLowerCase();
        let count = 0;
        let total = 0;
        rows.forEach((row) => {
            const matchC = !cid || row.dataset.customerId === cid;
            const matchP = !q || (row.dataset.product || '').includes(q);
            const show = matchC && matchP;
            row.style.display = show ? '' : 'none';
            if (show && row.tagName === 'TR') {
                count++;
                total += Number(row.dataset.gross || 0);
            }
        });
        if (count === 0 && rows.length > 0 && !rows.some((r) => r.tagName === 'TR')) {
            rows.forEach((r) => { if (r.style.display !== 'none') { count++; total += Number(r.dataset.gross || 0); } });
        }
        if (summaryBadge) summaryBadge.textContent = `${count} entrega(s) · ${money(total)}`;
    }
    customerFilter?.addEventListener('change', filterIndividual);
    productFilter?.addEventListener('input', filterIndividual);

    // Abertura dos modais Campo
    document.querySelectorAll('[data-buyer-open-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = document.getElementById(btn.dataset.buyerOpenModal);
            if (!modal) return;
            if (window.SgcOverlayManager?.open) window.SgcOverlayManager.open(modal);
            else { modal.hidden = false; modal.setAttribute('aria-hidden', 'false'); }
        });
    });

    // Prévia inline de imagens anexadas
    document.querySelectorAll('[data-buyer-preview-image]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = document.getElementById('buyer-doc-preview-modal');
            const img = document.getElementById('buyer-doc-preview-img');
            const download = document.getElementById('buyer-doc-preview-download');
            const title = modal?.querySelector('.campo-modal-title');
            if (!modal || !img) return;
            img.src = btn.dataset.buyerPreviewImage;
            if (download) download.href = btn.dataset.buyerPreviewDownload || btn.dataset.buyerPreviewImage;
            if (title) title.textContent = btn.dataset.buyerPreviewTitle || 'Visualizar documento';
            if (window.SgcOverlayManager?.open) window.SgcOverlayManager.open(modal);
            else { modal.hidden = false; modal.setAttribute('aria-hidden', 'false'); }
        });
    });

    // Copiar link autorizado
    document.querySelectorAll('[data-copy-link]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.dataset.copyLink;
            try {
                await navigator.clipboard.writeText(url);
                const prev = btn.innerHTML;
                btn.innerHTML = '<i class="ph ph-check" aria-hidden="true"></i> Copiado!';
                setTimeout(() => { btn.innerHTML = prev; }, 2000);
            } catch {
                window.prompt('Copie o link abaixo:', url);
            }
        });
    });
})();
</script>
@endpush
