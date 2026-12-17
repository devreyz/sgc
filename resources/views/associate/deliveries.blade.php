@extends('layouts.campo')

@section('title', 'Minhas entregas')
@section('page-title', 'Minhas entregas')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page ui-page" data-associate-page="deliveries">
    @include('associate._heading', ['headingTitle' => 'Minhas entregas', 'headingIcon' => 'ph-package', 'headingDescription' => 'Confira a situação e a distribuição dos seus produtos.'])
    @include('dot.shortcuts', ['commands' => ['Este mês' => 'Minhas entregas deste mês', 'Distribuições' => 'O que já foi distribuído das minhas entregas deste mês?']])
    <section class="member-panel delivery-section">
        <div class="member-metrics member-metrics--wide">
            <div class="member-metric overview-count"><span>Entregas</span><strong>—</strong></div>
            <div class="member-metric overview-count"><span>Aprovadas</span><strong>—</strong></div>
            <div class="member-metric overview-count"><span>Pendentes</span><strong>—</strong></div>
            <div class="member-metric delivery-overview-main"><span>Bruto distribuído</span><strong>—</strong></div>
        </div>
        <details class="member-details">
            <summary>Resumo financeiro da sua conta</summary>
            <div class="member-metrics member-metrics--wide member-details-body">
                @foreach(['Líquido', 'A receber', 'Pago', 'Taxas'] as $label)
                    <div class="member-metric financial-item-copy"><span>{{ $label }}</span><strong>—</strong></div>
                @endforeach
            </div>
        </details>
    </section>
    <section class="member-panel delivery-section">
        <nav class="portal-tabs" aria-label="Situação da entrega">
            @foreach(['' => 'Todas', 'pending' => 'Pendentes', 'approved' => 'Aprovadas', 'rejected' => 'Rejeitadas', 'cancelled' => 'Canceladas'] as $value => $label)
                <a @class(['portal-tab', 'delivery-status-tab', 'active' => request('status', '') === $value])
                   @if(request('status', '') === $value) aria-current="true" @endif
                   href="{{ route('associate.deliveries', $portalRoute + ($value === '' ? [] : ['status' => $value])) }}">{{ $label }}</a>
            @endforeach
        </nav>
        <details class="member-details" @if(request()->filled('project_id') || request()->filled('start_date') || request()->filled('end_date')) open @endif>
            <summary><i class="ph ph-funnel" aria-hidden="true"></i> Filtrar por projeto e data</summary>
            <form class="member-filter member-details-body delivery-filter-form" method="GET" action="{{ route('associate.deliveries', $portalRoute) }}">
                <label>Projeto<select name="project_id" id="delivery-project"><option value="">Todos os projetos</option></select></label>
                <label>De<input type="date" name="start_date" value="{{ request('start_date') }}"></label>
                <label>Até<input type="date" name="end_date" value="{{ request('end_date') }}"></label>
                <button class="member-button" type="submit">Aplicar</button>
            </form>
        </details>
    </section>
    <section class="member-panel delivery-section" aria-live="polite">
        <header class="member-panel-heading delivery-section-head"><h2>Histórico de entregas</h2></header>
        <div class="portal-skeleton"></div>
    </section>
</main>
@include('associate._ajax', ['dataUrl' => route('associate.data.deliveries', $portalRoute)])
@endsection
