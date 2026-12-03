@extends('layouts.campo')

@section('title', 'Minha carteira')
@section('page-title', 'Minha carteira')

@php
    $money = static fn ($value): string => 'R$ '.number_format((float) $value, 2, ',', '.');
    $avatarUrl = $user->avatar ? (\Illuminate\Support\Str::startsWith($user->avatar, ['http://', 'https://']) ? $user->avatar : Storage::url($user->avatar)) : null;
    $logoUrl = $tenant->logo ? (\Illuminate\Support\Str::startsWith($tenant->logo, ['http://', 'https://']) ? $tenant->logo : Storage::url($tenant->logo)) : null;
    $metrics = [
        'total_earned' => ['Recebido', 'ph-check-circle'],
        'pending_payment' => ['A receber', 'ph-clock'],
        'total_distributed' => ['Líquido das distribuições', 'ph-arrows-left-right'],
        'total_fees' => ['Taxas', 'ph-receipt'],
        'unbilled' => ['Aguardando emissão', 'ph-file-dashed'],
    ];
    $chartMax = max(1, ...array_map(fn ($key) => abs((float) $financialSummary[$key]), array_keys($metrics)));
@endphp

@push('styles')
<style>
    .wallet-page { grid-column: 1 / -1; margin-inline: auto; width: min(100%, 1060px); min-width: 0; }
    .wallet-page .wallet-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.12fr); gap: 1rem; align-items: start; }
    .wallet-page .wallet-panel { min-width: 0; padding: clamp(1rem, 2.5vw, 1.45rem); border: 1px solid var(--ui-color-border); border-radius: 16px; background: var(--ui-color-surface); box-shadow: var(--ui-shadow-sm); }
    .wallet-page h2 { margin: 0 0 1rem; font-size: 1.05rem; font-weight: 750; }
    .wallet-page .wallet-card { padding: clamp(.95rem, 3vw, 1.4rem); border-radius: 14px; background: var(--sgc-rail); color: var(--sgc-rail-text); }
    .wallet-page .wallet-card-header { display: flex; align-items: center; gap: .65rem; padding-bottom: .8rem; border-bottom: 1px solid var(--sgc-rail-divider); overflow-wrap: anywhere; }
    .wallet-page .wallet-card-header small { display: block; color: var(--sgc-accent); }
    .wallet-page .wallet-logo { width: 2.5rem; height: 2.5rem; flex: none; padding: .2rem; object-fit: contain; background: #fff; border-radius: .45rem; }
    .wallet-page .wallet-member { display: flex; gap: .8rem; align-items: center; margin-top: .95rem; }
    .wallet-page .wallet-photo { display: grid; place-items: center; width: 3.125rem; height: 3.125rem; object-fit: cover; border-radius: .6rem; background: var(--sgc-rail-hover); flex: none; }
    .wallet-page .wallet-member h3 { margin: 0; font-size: 1.05rem; line-height: 1.3; overflow-wrap: anywhere; }
    .wallet-page .wallet-card dl { display: flex; flex-wrap: wrap; gap: .7rem 1.2rem; margin: .85rem 0 0; }
    .wallet-page .wallet-card dt { color: var(--sgc-rail-muted); font-size: .72rem; }
    .wallet-page .wallet-card dd { margin: 0; font-weight: 650; overflow-wrap: anywhere; }
    .wallet-page .wallet-export { display: flex; align-items: center; justify-content: center; gap: .45rem; min-height: 44px; padding: .55rem .75rem; border-radius: .65rem; background: var(--ui-color-primary); color: var(--sgc-on-primary); font-weight: 750; text-decoration: none; }
    .wallet-page .wallet-export:hover { background: var(--ui-color-primary-strong); }
    .wallet-page .wallet-export-options { padding: .4rem 0; font-size: .84rem; }
    .wallet-page .wallet-export-options a { text-decoration: underline; color: var(--ui-color-text-secondary); }
    .wallet-page .wallet-metrics { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .65rem; margin: 0; }
    .wallet-page .wallet-metric { padding: .75rem; border: 1px solid var(--ui-color-border); border-radius: .65rem; background: var(--ui-color-surface-soft); min-width: 0; }
    .wallet-page .wallet-metric dt { color: var(--ui-color-text-secondary); font-size: .78rem; }
    .wallet-page .wallet-metric dd { margin: .2rem 0 .45rem; font-weight: 750; font-size: clamp(.94rem, 2vw, 1.2rem); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .wallet-page .wallet-meter { height: .3rem; border-radius: 999px; background: var(--ui-color-border); overflow: hidden; }
    .wallet-page .wallet-meter span { display: block; height: 100%; background: var(--ui-color-primary); }
    .wallet-page .wallet-transaction { display: grid; grid-template-columns: minmax(0,1fr) auto; gap: .65rem; padding: .75rem 0; border-bottom: 1px solid var(--ui-color-border); }
    .wallet-page .wallet-transaction:last-child { border-bottom: 0; padding-bottom: 0; }
    .wallet-page .wallet-transaction small { display: block; color: var(--ui-color-text-secondary); }
    .wallet-page .wallet-transaction strong { overflow-wrap: anywhere; }
    @media (max-width: 730px) { .wallet-page .wallet-layout { grid-template-columns: minmax(0,1fr); } }
</style>
@endpush

@section('content')
<div class="wallet-page">
    <div class="wallet-layout">
        @if($associate)
            <section class="wallet-panel" aria-labelledby="wallet-card-title">
                <h2 id="wallet-card-title">Carteirinha digital</h2>
                <article class="wallet-card">
                    <div class="wallet-card-header">
                        @if($logoUrl)<img class="wallet-logo" src="{{ $logoUrl }}" alt="">@endif
                        <div><small>Carteira de identificação</small><strong>{{ $tenant->name }}</strong></div>
                    </div>
                    <div class="wallet-member">
                        @if($avatarUrl)
                            <img class="wallet-photo" src="{{ $avatarUrl }}" alt="">
                        @else
                            <span class="wallet-photo" aria-hidden="true">{{ mb_strtoupper(mb_substr($memberDisplayName, 0, 2)) }}</span>
                        @endif
                        <h3>{{ $memberDisplayName }}</h3>
                    </div>
                    <dl>
                        <div><dt>Matrícula</dt><dd>{{ $membershipCard['member_number'] }}</dd></div>
                        @if($membershipCard['member_since'])
                            <div><dt>Admissão</dt><dd>{{ \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('d/m/Y') }}</dd></div>
                        @endif
                    </dl>
                </article>
                <div class="mt-3">
                    <a class="wallet-export" data-sgc-pdf href="{{ route('wallet.print-card', ['tenant' => $tenant->slug]) }}" title="Carteirinha digital">
                        <i class="ph ph-identification-card" aria-hidden="true"></i> Abrir PDF frente e verso
                    </a>
                    <details class="wallet-export-options">
                        <summary>Opções de impressão</summary>
                        <a data-sgc-pdf href="{{ route('wallet.print-card', ['tenant' => $tenant->slug, 'cut_marks' => 0]) }}">Abrir PDF sem marcas de recorte</a>
                    </details>
                </div>
            </section>
        @endif

        <section class="wallet-panel" aria-labelledby="wallet-summary-title">
            <h2 id="wallet-summary-title">Resumo financeiro</h2>
            <dl class="wallet-metrics">
                @foreach($metrics as $key => [$label, $icon])
                    @if($associate || !in_array($key, ['total_distributed', 'total_fees', 'unbilled'], true))
                        <div class="wallet-metric">
                            <dt><i class="ph {{ $icon }}" aria-hidden="true"></i> {{ $label }}</dt>
                            <dd>{{ $money($financialSummary[$key]) }}</dd>
                            <div class="wallet-meter" aria-hidden="true"><span style="width: {{ 100 * abs((float) $financialSummary[$key]) / $chartMax }}%"></span></div>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>

        <section class="wallet-panel" aria-labelledby="wallet-transactions-title">
            <h2 id="wallet-transactions-title">Transações recentes</h2>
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
