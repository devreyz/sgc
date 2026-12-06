@extends('layouts.campo')

@section('title', 'Meu extrato')
@section('page-title', 'Meu extrato')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page ui-page" data-associate-page="ledger">
    @if($memberActivity['contributions'])
        <a class="member-button member-button--quiet" href="{{ route('contributions.member', $portalRoute) }}"><i class="ph ph-hand-coins" aria-hidden="true"></i> Mensalidades e contribuições</a>
    @endif
    @include('associate._heading', ['headingTitle' => 'Meu extrato', 'headingIcon' => 'ph-wallet', 'headingDescription' => $memberActivity['sales'] ? 'Acompanhe seus recebimentos de vendas, comprovantes e pagamentos.' : 'Acompanhe suas movimentações na organização.'])
    @if($memberActivity['sales'])
        <section class="member-panel ledger-panel member-metrics member-metrics--wide" aria-label="Resumo financeiro">
            @foreach(['Total líquido', 'A receber', 'Recebido', 'Taxas'] as $label)
                <div class="member-metric ledger-summary-copy"><span>{{ $label }}</span><strong>-</strong></div>
            @endforeach
        </section>
    @endif
    @if($memberActivity['ledger'])
        @php
            $ledgerTabs = $memberActivity['sales'] ? ['receipts' => ['ph-receipt', 'Comprovantes'], 'payments' => ['ph-hand-coins', 'Recebimentos']] : [];
            $ledgerTabs['transactions'] = ['ph-clock-counter-clockwise', 'Movimentações'];
        @endphp
        <section class="member-panel" id="ledger-async-panel">
            <nav class="portal-tabs" aria-label="Seções do extrato">
                @foreach($ledgerTabs as $section => [$icon, $label])
                    <button class="portal-tab" type="button" data-ledger-tab="{{ $section }}" aria-controls="ledger-tab-content" aria-pressed="false"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
                @endforeach
            </nav>
            <div id="ledger-tab-content" aria-live="polite"><div class="portal-skeleton"></div></div>
        </section>
    @else
        <section class="member-panel">
            <p>Nenhuma movimentação registrada nesta organização.</p>
        </section>
    @endif
</main>
@if($memberActivity['ledger'])
    @include('associate._ajax', ['dataUrl' => str_replace('SECTION_TOKEN', '__SECTION__', route('associate.data.ledger', $portalRoute + ['section' => 'SECTION_TOKEN']))])
@endif
@endsection
