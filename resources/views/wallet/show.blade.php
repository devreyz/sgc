@extends('layouts.campo')

@section('title', 'Minha carteira')
@section('page-title', 'Minha carteira')

@php
    $money = static fn ($value): string => 'R$ '.number_format((float) $value, 2, ',', '.');
    $avatarUrl = $user->avatar ? (\Illuminate\Support\Str::startsWith($user->avatar, ['http://', 'https://']) ? $user->avatar : Storage::url($user->avatar)) : null;
    if ($associate?->card_photo_path) $avatarUrl = app(\App\Services\MemberCardPdf::class)->photo($associate, $user);
    $logoUrl = $tenant->logo ? (\Illuminate\Support\Str::startsWith($tenant->logo, ['http://', 'https://']) ? $tenant->logo : Storage::url($tenant->logo)) : null;
    $metrics = [
        'total_earned' => ['Recebido', 'ph-check-circle'],
        'pending_payment' => ['A receber', 'ph-clock'],
        'total_distributed' => ['Líquido das distribuições', 'ph-arrows-left-right'],
        'total_fees' => ['Taxas', 'ph-receipt'],
        'unbilled' => ['Aguardando emissão', 'ph-file-dashed'],
    ];
    $palette = \App\Support\MemberCardPalette::for($tenant);
    $memberDocument = \App\Support\DocumentMask::forCardOwner($associate?->cpf_cnpj);
    $memberCity = implode(' / ', array_filter([$associate?->city, $associate?->state]));
@endphp

@push('styles')
<style>
    .wallet-page { grid-column: 1 / -1; width: min(100%, 1080px); min-width: 0; margin-inline: auto; }
    .wallet-layout { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 1rem; align-items: start; }
    .wallet-panel { min-width: 0; padding: clamp(.85rem, 2.5vw, 1.35rem); border: 1px solid var(--ui-color-border); border-radius: 16px; background: var(--ui-color-surface); }
    .wallet-panel h2 { display: flex; align-items: center; gap: .45rem; margin: 0 0 .85rem; font-size: 1rem; font-weight: 750; }
    .wallet-panel h2 i { color: var(--ui-color-success-strong); font-size: 1.2rem; }
    .wallet-card { overflow: hidden; position: relative; isolation: isolate; border-radius: 28px; background: var(--card-primary); color: var(--card-on-primary); box-shadow: var(--ui-shadow-sm); }
    .wallet-card::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; opacity: .22; background: repeating-radial-gradient(circle at 100% 85%, transparent 0 26px, var(--card-accent) 27px, transparent 28px); }
    .wallet-card-header { display: grid; grid-template-columns: auto minmax(0,1fr); align-items: center; gap: .65rem; padding: 1.05rem 1.15rem .65rem; overflow-wrap: anywhere; }
    .wallet-card-header small { display: block; margin-bottom: .2rem; font-size: .62rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; }
    .wallet-logo { width: 2.4rem; height: 2.4rem; padding: .24rem; object-fit: contain; background: #fff; border-radius: .5rem; }
    .wallet-logo-fallback { display: grid; place-items: center; background: var(--card-accent); color: var(--card-on-accent); font-size: 1.35rem; }
    .wallet-member { display: grid; grid-template-columns: auto minmax(0,1fr); gap: .85rem; align-items: center; padding: 1rem; }
    .wallet-photo { width: clamp(3.6rem,14vw,5rem); aspect-ratio: 3 / 4; display: grid; place-items: center; object-fit: contain; border-radius: .6rem; border: 2px solid var(--card-accent); background: var(--card-accent); color: var(--card-on-accent); font-weight: 750; }
    .wallet-member h3 { margin: .18rem 0 0; font-size: clamp(.95rem, 4.5vw, 1.45rem); font-weight: 780; line-height: 1.15; overflow-wrap: anywhere; }
    .wallet-member small { font-size: .7rem; }
    .wallet-card dl { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(8rem,100%),1fr)); gap: .65rem 1rem; margin: 0 .55rem .55rem; padding: .85rem .95rem; border-radius: 19px; background: var(--ui-color-surface); color: var(--ui-color-text); }
    .wallet-card .wallet-card-number { font-variant-numeric: tabular-nums; }
    .wallet-card dt { font-size: .68rem; }
    .wallet-card dd { margin: 0; font-size: .86rem; font-weight: 760; overflow-wrap: anywhere; }
    .wallet-card-actions { display: grid; gap: .5rem; margin-top: .75rem; }
    .wallet-export { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; min-height: 44px; padding: .55rem .75rem; border-radius: .65rem; background: var(--sgc-accent); color: var(--sgc-on-accent); font-weight: 750; text-decoration: none; }
    .wallet-export:hover { background: var(--sgc-accent-hover); }
    .wallet-export-options { padding: .25rem 0; color: var(--ui-color-text-secondary); font-size: .83rem; }
    .wallet-export-options summary { cursor: pointer; margin-bottom: .3rem; }
    .wallet-export-options a { text-decoration: underline; color: inherit; }
    .wallet-metrics { margin: 0; }
    .wallet-metric { display: flex; justify-content: space-between; gap: .5rem; align-items: baseline; min-width: 0; padding: .7rem .1rem; border-bottom: 1px solid var(--ui-color-border); }
    .wallet-metric:last-child { border-bottom: 0; }
    .wallet-metric dt { color: var(--ui-color-text-secondary); font-size: .81rem; }
    .wallet-metric dd { margin: 0; text-align: end; font-weight: 750; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .wallet-metric.is-highlight { margin-bottom: .5rem; padding: .75rem; border: 0; border-radius: .65rem; background: var(--ui-color-success-soft); }
    .wallet-metric.is-highlight dd { color: var(--ui-color-success-strong); }
    .wallet-page .wallet-transaction { display: grid; grid-template-columns: minmax(0,1fr) auto; gap: .65rem; padding: .75rem 0; border-bottom: 1px solid var(--ui-color-border); }
    .wallet-page .wallet-transaction:last-child { border-bottom: 0; padding-bottom: 0; }
    .wallet-page .wallet-transaction small { display: block; color: var(--ui-color-text-secondary); }
    .wallet-page .wallet-transaction strong { overflow-wrap: anywhere; }
    .wallet-history { grid-column: 1 / -1; }
    @media (max-width: 730px) { .wallet-page .wallet-layout { grid-template-columns: minmax(0,1fr); } }
</style>
@endpush

@section('content')
<div class="wallet-page">
    <div class="wallet-layout">
        @if($associate)
            <section class="wallet-panel" aria-labelledby="wallet-card-title">
                <h2 id="wallet-card-title"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i>Carteirinha digital</h2>
                <article class="wallet-card" style="--card-primary: {{ $palette['primary'] }}; --card-on-primary: {{ $palette['onPrimary'] }}; --card-accent: {{ $palette['accent'] }}; --card-on-accent: {{ $palette['onAccent'] }}">
                    <div class="wallet-card-header">
                        @if($logoUrl)
                            <img class="wallet-logo" src="{{ $logoUrl }}" alt="">
                        @else
                            <span class="wallet-logo wallet-logo-fallback"><i class="ph-duotone ph-plant" aria-hidden="true"></i></span>
                        @endif
                        <div><small>Carteira de identificação</small><strong>{{ $tenant->name }}</strong></div>
                    </div>
                    <div class="wallet-member">
                        @if($avatarUrl)
                            <img class="wallet-photo" src="{{ $avatarUrl }}" alt="">
                        @else
                            <span class="wallet-photo" aria-hidden="true">{{ mb_strtoupper(mb_substr($memberDisplayName, 0, 2)) }}</span>
                        @endif
                        <div><small>Nome do membro</small><h3>{{ $memberDisplayName }}</h3></div>
                    </div>
                    <dl>
                            <div><dt>Matrícula</dt><dd class="wallet-card-number">{{ $membershipCard['member_number'] }}</dd></div>
                            @if($memberDocument !== '')
                                <div><dt>{{ strlen(preg_replace('/\D/', '', $memberDocument)) === 14 ? 'CNPJ' : 'CPF' }}</dt><dd class="wallet-card-number">{{ $memberDocument }}</dd></div>
                            @endif
                        @if($membershipCard['member_since'])
                            <div><dt>Admissão</dt><dd>{{ \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('d/m/Y') }}</dd></div>
                        @endif
                        @if($associate->rg)<div><dt>RG</dt><dd>{{ $associate->rg }}</dd></div>@endif
                        @if($associate->birth_date)<div><dt>Nascimento</dt><dd>{{ $associate->birth_date->format('d/m/Y') }}</dd></div>@endif
                        @if($memberCity !== '')<div><dt>Município</dt><dd>{{ $memberCity }}</dd></div>@endif
                        @if($associate->dap_caf)<div><dt>CAF / DAP</dt><dd>{{ $associate->dap_caf }}</dd></div>@endif
                        @if($associate->property_name)<div><dt>Propriedade</dt><dd>{{ $associate->property_name }}</dd></div>@endif
                    </dl>
                </article>
                <div class="wallet-card-actions">
                    <a class="wallet-export" href="{{ route('wallet.credential', ['tenant' => $tenant->slug]) }}">
                        <i class="ph ph-identification-card" aria-hidden="true"></i> Carteirinha com acesso
                    </a>
                    <a class="wallet-export" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', ['tenant' => $tenant->slug, 'preview' => 1]) }}" title="Carteirinha digital">
                        <i class="ph ph-identification-card" aria-hidden="true"></i> Prévia frente e verso sem código de acesso
                    </a>
                    <details class="wallet-export-options">
                        <summary>Opções de impressão</summary>
                        <a data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', ['tenant' => $tenant->slug, 'cut_marks' => 0, 'preview' => 1]) }}">Abrir PDF sem marcas de recorte</a>
                    </details>
                </div>
            </section>
        @endif

        <section class="wallet-panel" aria-labelledby="wallet-summary-title">
            <h2 id="wallet-summary-title"><i class="ph-duotone ph-wallet" aria-hidden="true"></i>Resumo financeiro</h2>
            <dl class="wallet-metrics">
                @foreach($metrics as $key => [$label, $icon])
                    @if($associate || !in_array($key, ['total_distributed', 'total_fees', 'unbilled'], true))
                        <div @class(['wallet-metric', 'is-highlight' => $key === 'pending_payment'])>
                            <dt><i class="ph {{ $icon }}" aria-hidden="true"></i> {{ $label }}</dt>
                            <dd>{{ $money($financialSummary[$key]) }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>

        <section class="wallet-panel wallet-history" aria-labelledby="wallet-transactions-title">
            <h2 id="wallet-transactions-title"><i class="ph-duotone ph-clock-counter-clockwise" aria-hidden="true"></i>Transações recentes</h2>
            @forelse($recentTransactions as $transaction)
                <article class="wallet-transaction">
                    <div>
                        <strong>{{ $transaction['description'] }}</strong>
                        <small>{{ \Illuminate\Support\Carbon::parse($transaction['date'])->format('d/m/Y') }} · {{ $transaction['project'] }}</small>
                    </div>
                    <div class="text-right">
                        <strong>{{ $transaction['type'] === 'income' ? '+' : '−' }} {{ $money($transaction['amount']) }}</strong>
                        <small>{{ match ($transaction['status']) {
                            'paid' => 'Pago', 'pending' => 'Pendente', 'approved' => 'Aprovado',
                            default => ucfirst((string) $transaction['status']),
                        } }}</small>
                    </div>
                </article>
            @empty
                <p>Sem movimentações recentes.</p>
            @endforelse
        </section>
    </div>
</div>
@endsection
